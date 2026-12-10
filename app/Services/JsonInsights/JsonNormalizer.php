<?php

namespace App\Services\JsonInsights;

use Carbon\CarbonImmutable;
use InvalidArgumentException;
use JsonMachine\Items;
use JsonMachine\JsonDecoder\ExtJsonDecoder;
use JsonMachine\RecursiveItems;
use stdClass;

class JsonNormalizer
{
    public function fromFile(string $path): array
    {
        if (filesize($path) > config('insights.stream_threshold_bytes')) {
            $containers = '';
            $first = $this->validateEnvelope($path, $containers);
            if ($first === '[') {
                return [$this->dataset(Items::fromFile($path, [
                    'decoder' => new ExtJsonDecoder(false, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING),
                ]), [], 'Dataset 1')];
            }
            $position = 0;
            $document = $this->materialize(RecursiveItems::fromFile($path, [
                'decoder' => new ExtJsonDecoder(false, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING),
            ]), $containers, $position);
        } else {
            $document = json_decode(file_get_contents($path), false, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        }

        return $this->normalize($document);
    }

    /** Validate the whole stream: JSON Machine stops after the first root value. */
    private function validateEnvelope(string $path, string &$containers): string
    {
        $stream = fopen($path, 'rb');
        $stack = [];
        $quoted = false;
        $escaped = false;
        $root = null;
        $complete = false;
        try {
            while (! feof($stream)) {
                $chunk = fread($stream, 65536);
                for ($i = 0, $length = strlen($chunk); $i < $length; $i++) {
                    $char = $chunk[$i];
                    if ($quoted) {
                        if ($escaped) {
                            $escaped = false;
                        } elseif ($char === '\\') {
                            $escaped = true;
                        } elseif ($char === '"') {
                            $quoted = false;
                        }

                        continue;
                    }
                    if (in_array($char, [' ', "\t", "\r", "\n"], true)) {
                        continue;
                    }
                    if ($complete || ord($char) < 32) {
                        throw new \JsonException('Invalid content outside a JSON value.');
                    }
                    if ($root === null) {
                        if ($char !== '[' && $char !== '{') {
                            throw new InvalidArgumentException('Use an array of objects or an Oracle results export.');
                        }
                        $root = $char;
                    }
                    if ($char === '"') {
                        $quoted = true;
                    } elseif ($char === '{' || $char === '[') {
                        $containers .= $char;
                        if (strlen($containers) > config('insights.max_cells')) {
                            throw new InvalidArgumentException('The file exceeds the configured structure limit.');
                        }
                        $stack[] = $char;
                        if (count($stack) >= 512) {
                            throw new \JsonException('JSON nesting exceeds 512 levels.');
                        }
                    } elseif ($char === '}' || $char === ']') {
                        if (array_pop($stack) !== ($char === '}' ? '{' : '[')) {
                            throw new \JsonException('Unbalanced JSON containers.');
                        }
                        $complete = $stack === [];
                    }
                }
            }
        } finally {
            fclose($stream);
        }
        if (! $complete || $quoted) {
            throw new \JsonException('Incomplete JSON document.');
        }

        return $root;
    }

    private function materialize(mixed $value, string $containers, int &$position, int $depth = 0): mixed
    {
        if ($depth >= 512) {
            throw new InvalidArgumentException('JSON nesting exceeds 512 levels.');
        }
        if (! $value instanceof RecursiveItems) {
            return $value;
        }
        $items = [];
        $object = $containers[$position++] === '{';
        foreach ($value as $key => $item) {
            $items[$key] = $this->materialize($item, $containers, $position, $depth + 1);
        }

        return $object ? (object) $items : $items;
    }

    public function normalize(mixed $document): array
    {
        $sets = [];
        if ($document instanceof stdClass && property_exists($document, 'results')) {
            if (! is_array($document->results)) {
                throw new InvalidArgumentException('The results property must be an array.');
            }
            foreach ($document->results as $index => $result) {
                if (! $result instanceof stdClass || ! isset($result->items) || ! is_array($result->items)) {
                    throw new InvalidArgumentException('Each result set must contain an items array.');
                }
                $sets[] = $this->dataset($result->items, $result->columns ?? [], 'Result '.($index + 1));
            }
        } elseif (is_array($document) && array_is_list($document)) {
            $sets[] = $this->dataset($document, [], 'Dataset 1');
        } elseif ($document instanceof stdClass) {
            $arrays = array_filter(get_object_vars($document), fn ($v) => is_array($v));
            if (count($arrays) === 1) {
                $sets[] = $this->dataset(reset($arrays), [], (string) array_key_first($arrays));
            } elseif (count($arrays) === 0) {
                $sets[] = $this->dataset([$document], [], 'Dataset 1');
            } else {
                throw new InvalidArgumentException('A wrapper must contain exactly one array of row objects.');
            }
        } else {
            throw new InvalidArgumentException('Use an array of objects, a results export, or a single row object.');
        }
        if ($sets === []) {
            throw new InvalidArgumentException('The file contains no result sets.');
        }
        if (array_sum(array_map(fn ($set) => count($set['rows']), $sets)) > config('insights.max_rows')) {
            throw new InvalidArgumentException('The file exceeds the configured row limit.');
        }

        return $sets;
    }

    private function dataset(iterable $items, mixed $metadata, string $name): array
    {
        if (! is_array($metadata)) {
            throw new InvalidArgumentException('Column metadata must be an array.');
        }
        $columns = [];
        foreach ($metadata as $column) {
            if (! $column instanceof stdClass || ! isset($column->name) || ! is_string($column->name)) {
                throw new InvalidArgumentException('Each column needs a name.');
            }
            $key = mb_strtolower(trim($column->name));
            if ($key === '' || isset($columns[$key])) {
                throw new InvalidArgumentException('Column metadata contains empty or duplicate names.');
            }
            $columns[$key] = ['key' => $key, 'label' => $this->label($column->name), 'hint' => is_string($column->type ?? null) ? strtoupper($column->type) : null];
        }
        $rows = [];
        foreach ($items as $item) {
            if (! $item instanceof stdClass) {
                throw new InvalidArgumentException('Every row must be a JSON object.');
            }
            $row = [];
            $this->flatten($item, '', $row);
            foreach ($row as $key => $value) {
                $columns[$key] ??= ['key' => $key, 'label' => $this->label($key), 'hint' => null];
            }
            $rows[] = $row;
            if (count($rows) > config('insights.max_rows')) {
                throw new InvalidArgumentException('The dataset exceeds the configured row limit.');
            }
            if (count($columns) > config('insights.max_columns') || count($rows) * count($columns) > config('insights.max_cells')) {
                throw new InvalidArgumentException('The dataset exceeds the configured column or cell limit.');
            }
        }
        foreach ($columns as $key => &$column) {
            $values = array_values(array_filter(array_column($rows, $key), fn ($v) => $v !== null));
            $parsed = array_map(fn ($v) => $this->date($v), $values);
            $date = preg_match(config('insights.roles.date'), $key) || preg_match('/^(DATE|TIMESTAMP)/', $column['hint'] ?? '') ||
                (count($values) > 0 && count(array_filter($parsed)) / count($values) > config('insights.date_ratio'));
            $column['type'] = $date ? 'date' : 'text';
            foreach ($rows as &$row) {
                $value = $row[$key] ?? null;
                if ($date) {
                    $row[$key] = $this->date($value)?->toIso8601String() ?? $value;
                } elseif (! preg_match(config('insights.roles.identifier'), $key)) {
                    $row[$key] = $this->number($value);
                } else {
                    $row[$key] = $value;
                }
            }
            unset($row);
            if (! $date) {
                $nonNull = array_filter(array_column($rows, $key), fn ($v) => $v !== null);
                if ((count($nonNull) > 0 || preg_match('/^(NUMBER|INTEGER|FLOAT|DECIMAL)/', $column['hint'] ?? '')) && count(array_filter($nonNull, fn ($v) => is_int($v) || is_float($v))) === count($nonNull)) {
                    $column['type'] = 'number';
                }
            }
        }
        unset($column);

        return ['name' => $name, 'columns' => array_values($columns), 'rows' => $rows];
    }

    private function flatten(mixed $value, string $prefix, array &$result): void
    {
        if ($value instanceof stdClass || is_array($value)) {
            if (is_array($value) && count(array_filter($value, fn ($v) => is_array($v) || is_object($v))) === 0) {
                $this->put($result, $prefix, implode(', ', array_filter(array_map(fn ($v) => $this->clean($v), $value), fn ($v) => $v !== null)));

                return;
            }
            if (count((array) $value) === 0 && $prefix !== '') {
                $this->put($result, $prefix, null);
            }
            foreach ($value as $key => $nested) {
                $this->flatten($nested, $prefix === '' ? (string) $key : $prefix.'.'.$key, $result);
            }
        } else {
            $this->put($result, $prefix, $value);
        }
    }

    private function put(array &$result, string $key, mixed $value): void
    {
        $key = mb_strtolower(trim($key));
        if ($key === '' || array_key_exists($key, $result)) {
            throw new InvalidArgumentException('Column names collide after flattening or case normalization.');
        }
        $result[$key] = $this->clean($value);
    }

    private function clean(mixed $value): mixed
    {
        if (is_bool($value)) {
            return $value ? 'Y' : 'N';
        }
        if (is_string($value)) {
            $value = trim($value);
            if ($value === '' || strcasecmp($value, 'null') === 0) {
                return null;
            }
        }

        return $value;
    }

    private function number(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }
        if (! preg_match('/^[+-]?(?:\d+|\d{1,3}(?:,\d{3})+)(?:\.\d+)?(?:[eE][+-]?\d+)?$/D', $value)) {
            return $value;
        }
        $plain = str_replace(',', '', $value);
        if (preg_match('/^[+-]?0\d/', $plain) || strlen(preg_replace('/\D/', '', $plain)) > 15) {
            return $value;
        }
        $number = $plain + 0;

        return is_finite((float) $number) ? $number : $value;
    }

    public function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || $value === '') {
            return null;
        }
        try {
            if (preg_match('/^\d{4}-\d{2}-\d{2}(?:[T ]\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|[+-]\d{2}:?\d{2})?)?$/D', $value)) {
                [$year, $month, $day] = array_map('intval', explode('-', substr($value, 0, 10)));
                if (! checkdate($month, $day, $year)) {
                    return null;
                }
                if (strlen($value) > 10 && ((int) substr($value, 11, 2) > 23 || (int) substr($value, 14, 2) > 59 || (int) substr($value, 17, 2) > 59)) {
                    return null;
                }

                return CarbonImmutable::parse($value, 'UTC')->utc();
            }
            if (preg_match('/^\d{2}-[A-Za-z]{3}-\d{2}$/D', $value)) {
                $date = CarbonImmutable::createFromFormat('!d-M-y', $value, 'UTC');
                if ($date && strcasecmp($date->format('d-M-y'), $value) === 0) {
                    return $date;
                }
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }

    private function label(string $name): string
    {
        return mb_convert_case(str_replace(['_', '.'], ' ', trim($name)), MB_CASE_TITLE);
    }
}

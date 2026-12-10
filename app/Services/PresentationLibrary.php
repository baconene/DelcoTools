<?php

namespace App\Services;

use Illuminate\Support\Carbon;

/**
 * Lists the public presentations: every .html file in public/presentations, served by the web server without sign-in.
 */
class PresentationLibrary
{
    public const FOLDER = 'presentations';

    /**
     * @return list<array{file: string, path: string, url: string, title: string, summary: string, ticket: string|null, updated: Carbon, size: int}>
     */
    public function all(): array
    {
        $folder = public_path(self::FOLDER);
        if (! is_dir($folder)) {
            return [];
        }

        $notes = config('delco.presentations', []);
        $items = [];
        foreach (glob($folder.DIRECTORY_SEPARATOR.'*.html') ?: [] as $file) {
            $name = basename($file);
            $head = (string) file_get_contents($file, false, null, 0, 8192);
            $note = $notes[$name] ?? [];
            $path = '/'.self::FOLDER.'/'.rawurlencode($name);
            $items[] = [
                'file' => $name,
                'path' => $path,
                'url' => url($path),
                'title' => $note['title'] ?? $this->tag($head, '/<title>(.*?)<\/title>/is') ?? $name,
                'summary' => $note['summary'] ?? $this->tag($head, '/<meta\s+name="description"\s+content="([^"]*)"/i') ?? '',
                'ticket' => $note['ticket'] ?? null,
                'updated' => Carbon::createFromTimestamp(filemtime($file)),
                'size' => (int) filesize($file),
            ];
        }
        usort($items, fn (array $a, array $b) => $b['updated'] <=> $a['updated']);

        return $items;
    }

    private function tag(string $html, string $pattern): ?string
    {
        if (! preg_match($pattern, $html, $match)) {
            return null;
        }
        $text = trim(html_entity_decode(strip_tags($match[1]), ENT_QUOTES | ENT_HTML5));

        return $text === '' ? null : $text;
    }
}

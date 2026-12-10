<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class JsonUploadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return ! config('insights.require_login') || $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'files' => ['required', 'array', 'min:1', 'max:'.config('insights.max_files')],
            'files.*' => ['required', 'file', 'extensions:json', 'mimetypes:application/json,text/plain', 'max:'.config('insights.max_file_kb')],
        ];
    }

    public function messages(): array
    {
        return ['files.*.max' => 'Each JSON file must be no larger than '.(config('insights.max_file_kb') / 1024).' MB.', 'files.*.mimetypes' => 'Please upload a JSON or plain-text JSON export.', 'files.*.extensions' => 'Each uploaded file must have a .json extension.'];
    }
}

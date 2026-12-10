<?php

namespace Database\Factories;

use App\Models\Upload;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Upload> */
class UploadFactory extends Factory
{
    public function definition(): array
    {
        return ['user_id' => User::factory(), 'original_name' => 'report.json', 'path' => 'uploads/'.fake()->uuid().'.json', 'size' => 2, 'datasets' => [], 'expires_at' => now()->addDay()];
    }
}

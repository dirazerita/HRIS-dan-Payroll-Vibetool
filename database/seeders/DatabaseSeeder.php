<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(DasarSeeder::class);
        if (config('app.demo')) {
            $this->call(ContohSeeder::class);
        }
    }
}

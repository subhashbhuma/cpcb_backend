<?php

namespace Database\Seeders;

use App\Models\Page;
use Illuminate\Database\Seeder;

class DeletePageSeeder extends Seeder
{

    public function run(): void
    {
        Page::where('id', 399)->delete();

        // 469:: new page
    }
}

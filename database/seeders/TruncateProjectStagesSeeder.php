<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TruncateProjectStagesSeeder extends Seeder
{
    /**
     * Truncate project_stage_histories and project_stages tables.
     * Intended to be run separately; not registered in DatabaseSeeder.
     */
    public function run(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0;');

        try {
            DB::table('project_stage_histories')->truncate();
            DB::table('project_stages')->truncate();
            DB::table('stage_templates')->truncate();
            DB::table('stage_template_items')->truncate();
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1;');
        }
    }
}

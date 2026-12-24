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
            // Reset project stage and template references
            DB::table('projects')->update([
                'project_stage_id' => null,
                'stage_template_id' => null,
                'stage_template_name' => null,
            ]);

            // Clear project stage data
            DB::table('project_stage_histories')->truncate();
            DB::table('project_stage_roadmaps')->truncate();

            // Clear stage template data
            DB::table('stage_template_items')->truncate();
            DB::table('stage_templates')->truncate();

            // Clear master stages
            DB::table('project_stages')->truncate();
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1;');
        }
    }
}

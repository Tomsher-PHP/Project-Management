<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('smo_statuses', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('code', 60)->unique();
            $table->string('color', 7);
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
        $order = 0;
        foreach ([
            'planned'=>['Planned','#64748B'],'content_created'=>['Content Created','#3B82F6'],
            'pending_approval'=>['Waiting for Approval','#D97706'],'changes_requested'=>['Changes Requested','#EA580C'],
            'approved'=>['Approved','#16A34A'],'scheduled'=>['Scheduled','#7C3AED'],'published'=>['Published','#15803D'],
            'rejected'=>['Rejected','#DC2626'],'cancelled'=>['Cancelled','#6B7280'],
        ] as $code => [$name, $color]) {
            DB::table('smo_statuses')->insert(['code'=>$code,'name'=>$name,'color'=>$color,'is_system'=>true,
                'is_active'=>true,'sort_order'=>($order += 10),'created_at'=>now(),'updated_at'=>now()]);
        }
        Schema::create('project_smo_additional_requirements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('project_timeline_id')->nullable()->constrained('project_timelines', indexName:'smo_extra_timeline_fk')->nullOnDelete();
            $table->foreignId('smo_platform_id')->constrained('smo_platforms', indexName:'smo_extra_platform_fk')->restrictOnDelete();
            $table->foreignId('smo_content_type_id')->constrained('smo_content_types', indexName:'smo_extra_type_fk')->restrictOnDelete();
            $table->unsignedTinyInteger('monthly_target');
            $table->string('scope', 20);
            $table->date('start_month');
            $table->date('end_month');
            $table->json('schedule_days');
            $table->boolean('last_day')->default(false);
            $table->string('billing_type', 10);
            $table->text('reason');
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users', indexName:'smo_extra_creator_fk')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users', indexName:'smo_extra_updater_fk')->nullOnDelete();
            $table->timestamps();
            $table->index(['project_id','project_timeline_id','is_active'], 'smo_extra_project_timeline_idx');
        });
        // The preceding calendar migration used this explicit FK name.
        Schema::table('project_smo_posts', function (Blueprint $table) {
            $table->dropForeign('smo_posts_configuration_fk');
        });
        Schema::table('project_smo_posts', function (Blueprint $table) {
            // Existing regular (configuration_id, allocated_date) unique key remains.
            // Additional allocations have NULL configuration_id and their own unique key.
            $table->unsignedBigInteger('project_smo_content_configuration_id')->nullable()->change();
            $table->foreignId('additional_requirement_id')->nullable()->constrained('project_smo_additional_requirements', indexName:'smo_post_extra_fk')->cascadeOnDelete();
            $table->foreignId('smo_status_id')->nullable()->constrained('smo_statuses', indexName:'smo_post_status_fk')->restrictOnDelete();
            $table->string('allocation_type', 12)->default('regular');
            $table->string('billing_type', 10)->nullable();
            $table->unsignedInteger('workflow_version')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->unique(['additional_requirement_id','allocated_date'], 'smo_extra_allocation_unique');
        });
        Schema::table('project_smo_posts', function (Blueprint $table) {
            $table->foreign('project_smo_content_configuration_id','smo_posts_configuration_fk')
                ->references('id')->on('project_smo_content_configurations')->cascadeOnDelete();
        });
        $planned = DB::table('smo_statuses')->where('code','planned')->value('id');
        $created = DB::table('smo_statuses')->where('code','content_created')->value('id');
        DB::table('project_smo_posts')->whereNull('prepared_at')->update(['smo_status_id'=>$planned]);
        DB::table('project_smo_posts')->whereNotNull('prepared_at')->update(['smo_status_id'=>$created]);

        Schema::create('project_smo_requirement_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects', indexName:'smo_req_history_project_fk')->cascadeOnDelete();
            $table->foreignId('project_timeline_id')->nullable()->constrained('project_timelines', indexName:'smo_req_history_timeline_fk')->nullOnDelete();
            $table->string('subject_type',30);
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('action',50);
            $table->json('before_values')->nullable();
            $table->json('after_values')->nullable();
            $table->text('reason')->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users', indexName:'smo_req_history_actor_fk')->nullOnDelete();
            $table->string('actor_name')->nullable();
            $table->timestamps();
            $table->index(['project_id','id'], 'smo_req_history_project_idx');
        });

        Schema::create('project_smo_post_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects', indexName:'smo_status_history_project_fk')->cascadeOnDelete();
            $table->foreignId('project_timeline_id')->nullable()->constrained('project_timelines', indexName:'smo_status_history_timeline_fk')->nullOnDelete();
            $table->foreignId('post_id')->nullable()->constrained('project_smo_posts', indexName:'smo_status_history_post_fk')->nullOnDelete();
            $table->unsignedBigInteger('post_reference');
            $table->string('post_title')->nullable();
            $table->string('platform_name')->nullable();
            $table->string('content_type_name')->nullable();
            $table->date('allocated_date')->nullable();
            $table->string('from_code',60)->nullable();
            $table->string('from_name',100)->nullable();
            $table->string('to_code',60);
            $table->string('to_name',100);
            $table->string('action',50);
            $table->text('remarks')->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users', indexName:'smo_status_history_actor_fk')->nullOnDelete();
            $table->string('actor_name')->nullable();
            $table->timestamps();
            $table->index(['project_id','id'], 'smo_status_history_project_idx');
        });

        // Existing requirements are a baseline as of migration, NOT invented original history.
        DB::table('project_smo_content_configurations as c')
            ->leftJoin('smo_platforms as p','p.id','=','c.smo_platform_id')
            ->leftJoin('smo_content_types as t','t.id','=','c.smo_content_type_id')
            ->select('c.*','p.name as platform_name','t.name as content_type_name')
            ->chunkById(250, function ($rows) {
                $batch = [];
                foreach ($rows as $row) {
                    $data = (array) $row;
                    $data['schedule_rules'] = json_decode($data['schedule_rules'] ?? '[]', true);
                    $batch[] = ['project_id'=>$row->project_id,'subject_type'=>'configuration','subject_id'=>$row->id,
                        'action'=>'baseline_imported','after_values'=>json_encode($data, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
                        'reason'=>'Existing configuration captured at workflow installation; earlier revisions are unavailable.',
                        'created_at'=>now(),'updated_at'=>now()];
                }
                DB::table('project_smo_requirement_histories')->insert($batch);
            }, 'c.id', 'id');
    }

    public function down(): void
    {
        // Downgrading would destroy actual extra content/history. Refuse after feature use.
        if (DB::table('project_smo_additional_requirements')->exists()
            || DB::table('project_smo_post_status_histories')->exists()
            || DB::table('project_smo_requirement_histories')->where('action','!=','baseline_imported')->exists()) {
            throw new \RuntimeException('SMO workflow has live usage. Restore a pre-upgrade backup rather than discarding its history.');
        }
        Schema::dropIfExists('project_smo_post_status_histories');
        Schema::dropIfExists('project_smo_requirement_histories');
        Schema::table('project_smo_posts', function (Blueprint $table) {
            $table->dropForeign('smo_posts_configuration_fk');
            $table->dropForeign('smo_post_extra_fk');
            $table->dropUnique('smo_extra_allocation_unique');
            $table->dropForeign('smo_post_status_fk');
            $table->dropColumn(['additional_requirement_id','smo_status_id','allocation_type','billing_type','workflow_version','published_at']);
            $table->unsignedBigInteger('project_smo_content_configuration_id')->nullable(false)->change();
        });
        Schema::table('project_smo_posts', function (Blueprint $table) {
            $table->foreign('project_smo_content_configuration_id','smo_posts_configuration_fk')
                ->references('id')->on('project_smo_content_configurations')->cascadeOnDelete();
        });
        Schema::dropIfExists('project_smo_additional_requirements');
        Schema::dropIfExists('smo_statuses');
    }
};

<?php

namespace Database\Seeders;

use App\Models\LeaveType;
use Illuminate\Database\Seeder;

class LeaveTypeSeeder extends Seeder
{
    public function run(): void
    {
        $leaveTypes = [
            [
                'name' => 'Annual Leave',
                'code' => 'ANNUAL',
                'description' => 'Annual vacation leave.',
                'is_file_upload_required' => false,
                'is_paid' => true,
                'paid_type' => 'full_paid',
                'status' => true,
                'color' => '#3B82F6',
            ],
            [
                'name' => 'Sick Leave',
                'code' => 'SICK',
                'description' => 'Leave taken due to illness or medical reasons.',
                'is_file_upload_required' => true,
                'is_paid' => true,
                'paid_type' => 'full_paid',
                'status' => true,
                'color' => '#EF4444',
            ],
            [
                'name' => 'Unpaid Leave',
                'code' => 'UNPAID',
                'description' => 'Leave taken without pay.',
                'is_file_upload_required' => false,
                'is_paid' => false,
                'paid_type' => 'unpaid',
                'status' => true,
                'color' => '#6B7280',
            ],
            [
                'name' => 'Emergency Leave',
                'code' => 'EMERGENCY',
                'description' => 'Leave taken due to an unexpected emergency.',
                'is_file_upload_required' => false,
                'is_paid' => true,
                'paid_type' => 'full_paid',
                'status' => true,
                'color' => '#F97316',
            ],
            [
                'name' => 'Full Paid Maternity Leave',
                'code' => 'MATERNITY_FULL',
                'description' => 'Maternity leave with full pay.',
                'is_file_upload_required' => false,
                'is_paid' => true,
                'paid_type' => 'full_paid',
                'status' => true,
                'color' => '#EC4899',
            ],
            [
                'name' => 'Half Paid Maternity Leave',
                'code' => 'MATERNITY_HALF',
                'description' => 'Maternity leave with half pay.',
                'is_file_upload_required' => false,
                'is_paid' => true,
                'paid_type' => 'half_paid',
                'status' => true,
                'color' => '#A855F7',
            ],
        ];

        foreach ($leaveTypes as $leaveType) {
            LeaveType::updateOrCreate(
                ['code' => $leaveType['code']],
                $leaveType
            );
        }
    }
}

<?php
namespace Database\Seeders;
use App\Models\SmoStatus;
use Illuminate\Database\Seeder;

class SmoStatusSeeder extends Seeder
{
    public function run(): void
    {
        $order = 0;
        foreach (SmoStatus::DEFAULTS as $code => [$name, $color]) {
            SmoStatus::firstOrCreate(['code'=>$code], ['name'=>$name,'color'=>$color,'is_system'=>true,
                'is_active'=>true,'sort_order'=>($order += 10)]);
        }
    }
}

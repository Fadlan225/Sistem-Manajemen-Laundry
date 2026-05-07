<?php

namespace Database\Seeders;

use App\Models\Branch;
use Illuminate\Database\Seeder;

class BranchSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $branches = [
            [
                'name' => 'HiWash AWS',
                'address' => 'Jl. Abdul Wahab Sjahranie, Gn. Kelua, Kec. Samarinda Ulu, Kota Samarinda, Kalimantan Timur',
                'phone' => '085117269231',
                'latitude' => -0.4624728,
                'longitude' => 117.139888,
                'is_active' => true,
            ],
            [
                'name' => 'HiWash DR Sutomo',
                'address' => 'Jl. Dr. Sutomo, Sidodadi, Kec. Samarinda Ulu, Kota Samarinda, Kalimantan Timur',
                'phone' => '085186869231',
                'latitude' => -0.4799366,
                'longitude' => 117.1472161,
                'is_active' => true,
            ],
            [
                'name' => 'HiWash Suryanata',
                'address' => 'Jl. Pangeran Suryanata, Air Putih, Kec. Samarinda Ulu, Kota Samarinda, Kalimantan Timur',
                'phone' => '085117629231',
                'latitude' => -0.4692581,
                'longitude' => 117.1216968,
                'is_active' => true,
            ],
        ];

        foreach ($branches as $branch) {
            Branch::updateOrCreate(
                ['name' => $branch['name']],
                $branch
            );
        }
    }
}

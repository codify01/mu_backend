<?php

namespace Database\Seeders;

use App\Models\Plan;
use App\Models\Product;
use App\Models\Stockist;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class PlanSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Plan::create([
            'name' => 'Lunch',
            'price' => 14000.00,
            'point_value' => 10,
            'products' => json_encode([
                'name' => 'herbal_extract',
                'quantity' => 1,
            ])
        ]);
        Plan::create([
            'name' => 'Ignite',
            'price' => 28000.00,
            'point_value' => 30,
            'products' => json_encode([
                'name' => 'herbal_extract',
                'quantity' => 2,
            ])
        ]);
        Plan::create([
            'name' => 'Momentum',
            'price' => 70000.00,
            'point_value' => 80,
            'products' => json_encode([
                'name' => 'herbal_extract',
                'quantity' => 5,
            ])
        ]);
        Plan::create([
            'name' => 'Power',
            'price' => 182000.00,
            'point_value' => 200,
            'products' => json_encode([
                'name' => 'herbal_extract',
                'quantity' => 13,
            ])
        ]);
        Plan::create([
            'name' => 'Scale',
            'price' => 406000.00,
            'point_value' => 500,
            'products' => json_encode([
                'name' => 'herbal_extract',
                'quantity' => 29,
            ])
        ]);
        Plan::create([
            'name' => 'Turbo',
            'price' => 700000.00,
            'point_value' => 700,
            'products' => json_encode([
                'name' => 'herbal_extract',
                'quantity' => 50,
            ])
        ]);
        Plan::create([
            'name' => 'Legend',
            'price' => 1050000.00,
            'point_value' => 1000,
            'products' => json_encode([
                'name' => 'herbal_extract',
                'quantity' => 75,
            ])
        ]);
        Product::create([
            'product_name' => 'herbal_extract',
            'product_description' => 'lorem ecjdf ddinc jeddcudi dciud bdfid ',
            'product_image' => '/jbd/bjsd/addjnd',
            'product_pv' => 10,
            'price' => 2000,
            'in_stock' => 200,
        ]);
        User::create([
            'username' => env('ADMIN_NAME', 'admin_user'),
            'first_name' => env('ADMIN_NAME', 'Admin'),
            'last_name' => env('ADMIN_NAME', 'Admin'),
            'email' => env('ADMIN_EMAIL'),
            'password' => bcrypt('password123'),
            'date_of_birth' => '1990-01-01',
            'mobile' => '000-000-0000',
            'city' => 'Admin City',
            'state' => 'Admin State',
            'country' => 'Admin Country',
            'gender' => 'male',
            'plan' => 7,
            'stockist' => 1,
            'role' => 'admin',
            'is_admin' => 1,
            'enabled' => true,
        ]);
    }
}
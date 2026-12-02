<?php

namespace Database\Seeders;

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
    

        // 2. Seed 1 Akun User untuk Masing-Masing dari 5 Role (Untuk Testing Sistem dari Awal)
        $commonPassword = Hash::make('password');

        $direktur = User::updateOrCreate(
            ['email' => 'direktur@technodrives.co.id'],
            [
                'name' => 'Bambang Soedirgo',
                'password' => $commonPassword,
                'role' => 'direktur',
                'department' => ['Direksi', 'Manajemen Eksekutif'],
                'avatar' => 'avatars/bambang.jpg',
                'phone' => '081122334455',
                'bank_name' => 'BCA',
                'bank_account_number' => '1112223334',
                'bank_account_holder' => 'Bambang Soedirgo',
                'is_active' => true,
            ]
        );

        User::updateOrCreate(
            ['email' => 'admin@technodrives.co.id'],
            [
                'name' => 'Super Admin IT',
                'password' => $commonPassword,
                'role' => 'super_admin',
                'department' => ['IT & Systems', 'Infrastruktur Jaringan'],
                'avatar' => 'avatars/superadmin.jpg',
                'phone' => '081234567890',
                'bank_name' => 'Mandiri',
                'bank_account_number' => '9988776655',
                'bank_account_holder' => 'Super Admin IT',
                'is_active' => true,
            ]
        );

        User::updateOrCreate(
            ['email' => 'finance@technodrives.co.id'],
            [
                'name' => 'Dewi Lestari',
                'password' => $commonPassword,
                'role' => 'finance',
                'manager_id' => $direktur->id,
                'department' => ['Finance & Accounting', 'Perpajakan'],
                'avatar' => 'avatars/dewi.jpg',
                'phone' => '081399887766',
                'bank_name' => 'BCA',
                'bank_account_number' => '5544332211',
                'bank_account_holder' => 'Dewi Lestari',
                'is_active' => true,
            ]
        );

        $atasan = User::updateOrCreate(
            ['email' => 'atasan@technodrives.co.id'],
            [
                'name' => 'Indri Handayani',
                'password' => $commonPassword,
                'role' => 'atasan',
                'manager_id' => $direktur->id,
                'department' => ['Operasional & Engineering', 'Perencanaan Proyek'],
                'avatar' => 'avatars/indri.jpg',
                'phone' => '081288776655',
                'bank_name' => 'BCA',
                'bank_account_number' => '3322114455',
                'bank_account_holder' => 'Indri Handayani',
                'is_active' => true,
            ]
        );

        User::updateOrCreate(
            ['email' => 'karyawan@technodrives.co.id'],
            [
                'name' => 'Ahmad Maulidun',
                'password' => $commonPassword,
                'role' => 'karyawan',
                'manager_id' => $atasan->id,
                'department' => ['Engineering & Commissioning', 'Instalasi Lapangan'],
                'avatar' => 'avatars/ahmad.jpg',
                'phone' => '081577665544',
                'bank_name' => 'BCA',
                'bank_account_number' => '7788990011',
                'bank_account_holder' => 'Ahmad Maulidun',
                'is_active' => true,
            ],
            ['email' => 'hilman@technodrives.co.id'],
            [
                'name' => 'Hilman Prasetyo',
                'password' => $commonPassword,
                'role' => 'karyawan',
                'manager_id' => $atasan->id,
                'department' => ['Engineering & Commissioning', 'Instalasi Lapangan'],
                'avatar' => 'avatars/hilman.jpg',
                'phone' => '081577665544',
                'bank_name' => 'BCA',
                'bank_account_number' => '7788990011',
                'bank_account_holder' => 'Hilman Prasetyo',
                'is_active' => true,
            ]
        );
    }
}

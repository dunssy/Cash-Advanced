<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class EmployeeHierarchySeeder extends Seeder
{
    public function run(): void
    {
        // 1. Direktur: Dwi Haryanto (Atasan langsung dari Febi Irawan, Ell Cezar, Indri Handayani)
        $dwi = User::updateOrCreate(
            ['email' => 'dwi.haryanto@technodrives.co.id'],
            [
                'name' => 'Dwi Haryanto',
                'password' => Hash::make('dwi123'),
                'role' => 'direktur',
                'manager_id' => null,
                'department' => ['Direksi', 'Manajemen Eksekutif'],
                'is_active' => true,
            ]
        );

        // 2. Atasan (Supervisor) di bawah Direktur Dwi Haryanto:
        //    - Febi Irawan (Operasional Site)
        //    - Ell Cezar (Operasional Site)
        //    - Indri Handayani (Operasional Office & Support) -> update existing id=4 bila ada
        $febi = User::updateOrCreate(
            ['email' => 'feby.irawan@technodrives.co.id'],
            [
                'name' => 'Febi Irawan',
                'password' => Hash::make('feby123'),
                'role' => 'atasan',
                'manager_id' => $dwi->id,
                'department' => ['Supervisor', 'Operasional Site'],
                'is_active' => true,
            ]
        );

        $cezar = User::updateOrCreate(
            ['email' => 'ell.cezar@technodrives.co.id'],
            [
                'name' => 'Ell Cezar',
                'password' => Hash::make('cezar123'),
                'role' => 'atasan',
                'manager_id' => $dwi->id,
                'department' => ['Supervisor', 'Operasional Site'],
                'is_active' => true,
            ]
        );

        $indriExisting = User::where('email', 'atasan@technodrives.co.id')
            ->orWhere('email', 'indri.handayani@technodrives.co.id')
            ->first();

        if ($indriExisting) {
            $indriExisting->update([
                'name' => 'Indri Handayani',
                'email' => 'indri.handayani@technodrives.co.id',
                'password' => Hash::make('indri123'),
                'role' => 'atasan',
                'manager_id' => $dwi->id,
                'department' => ['Supervisor', 'Operasional Office & Support'],
                'is_active' => true,
            ]);
            $indri = $indriExisting;
        } else {
            $indri = User::create([
                'name' => 'Indri Handayani',
                'email' => 'indri.handayani@technodrives.co.id',
                'password' => Hash::make('indri123'),
                'role' => 'atasan',
                'manager_id' => $dwi->id,
                'department' => ['Supervisor', 'Operasional Office & Support'],
                'is_active' => true,
            ]);
        }

        // Pastikan ketiga atasan memiliki relasi manager_id -> Dwi di pivot user_managers
        $febi->managers()->sync([$dwi->id]);
        $cezar->managers()->sync([$dwi->id]);
        $indri->managers()->sync([$dwi->id]);

        // 3. Bawahan khusus Indri Handayani (Office & Operational Support)
        //    Hanya dapat di-approve oleh Indri Handayani
        $indriSubordinates = [
            [
                'name' => 'Tasya',
                'email' => 'tasya@technodrives.co.id',
                'password' => 'tasya123',
                'department' => ['Office Support'],
            ],
            [
                'name' => 'Anik',
                'email' => 'anik@technodrives.co.id',
                'password' => 'anik123',
                'department' => ['Office Support'],
            ],
            [
                'name' => 'Yuga Kurniawan',
                'email' => 'yuga.kurniawan@technodrives.co.id',
                'password' => 'yuga123',
                'department' => ['Office Support'],
            ],
            [
                'name' => 'Muhammad Ghifari Hasan',
                'email' => 'ghifari.hasan@technodrives.co.id',
                'password' => 'ghifari123',
                'department' => ['Accounting', 'Office Support'],
            ],
            [
                'name' => 'Bahri',
                'email' => 'bahri@technodrives.co.id',
                'password' => 'bahri123',
                'department' => ['Operational Support'],
            ],
            [
                'name' => 'Sutiadi',
                'email' => 'sutiadi@technodrives.co.id',
                'password' => 'sutiadi123',
                'department' => ['Operational Support'],
            ],
        ];

        foreach ($indriSubordinates as $row) {
            $emp = User::updateOrCreate(
                ['email' => $row['email']],
                [
                    'name' => $row['name'],
                    'password' => Hash::make($row['password']),
                    'role' => 'karyawan',
                    'manager_id' => $indri->id,
                    'department' => $row['department'],
                    'is_active' => true,
                ]
            );
            $emp->managers()->sync([$indri->id]);
        }

        // 4. Bawahan bersama Febi Irawan & Ell Cezar (Electrical Engineer & QHSE / Operasional Site)
        //    Dapat di-approve oleh Febi Irawan maupun Ell Cezar
        $siteSubordinates = [
            ['name' => 'Aji Rizal Nur Saputra', 'email' => 'ajirizal@technodrives.co.id', 'password' => 'aji123', 'department' => ['Electrical Engineer']],
            ['name' => 'Ade Wahidin', 'email' => 'adeewahidin@technodrives.co.id', 'password' => 'ade123', 'department' => ['Electrical Engineer']],
            ['name' => 'Deandra Alim Arindito', 'email' => 'deandra@technodrives.co.id', 'password' => 'deandra123', 'department' => ['Electrical Engineer']],
            ['name' => 'Novetus Fabiola', 'email' => 'novetus.fabiola@technodrives.co.id', 'password' => 'novetus123', 'department' => ['Electrical Engineer']],
            ['name' => 'Fajar Arifin', 'email' => 'fajar.arifin@technodrives.co.id', 'password' => 'fajar123', 'department' => ['Electrical Engineer']],
            ['name' => 'Didik Dwi Andrianto', 'email' => 'didik.dwiandrianto@technodrives.co.id', 'password' => 'didik123', 'department' => ['Electrical Engineer']],
            ['name' => 'Agung Hary Prastio', 'email' => 'agung.hary@technodrives.co.id', 'password' => 'agung123', 'department' => ['QHSE Representative']],
            ['name' => 'M Agung Purnomo', 'email' => 'agung.purnomo@technodrives.co.id', 'password' => 'purnomo123', 'department' => ['Electrical Engineer']],
            ['name' => 'Milenanto Ade Purnomo', 'email' => 'milenanto.purnomo@technodrives.co.id', 'password' => 'milenanto123', 'department' => ['Electrical Engineer']],
            ['name' => 'Muhammad Fauzi Faturrahman', 'email' => 'fatur@technodrives.co.id', 'password' => 'fatur123', 'department' => ['Electrical Engineer']],
            ['name' => 'Adam Malik', 'email' => 'adam.malik@technodrives.co.id', 'password' => 'adam123', 'department' => ['Electrical Engineer']],
            ['name' => 'Dani Anwar', 'email' => 'dani.anwar@technodrives.co.id', 'password' => 'dani123', 'department' => ['Electrical Engineer']],
            ['name' => 'Rizky Alfian Saputra', 'email' => 'rizky.alfian@technodrives.co.id', 'password' => 'rizky123', 'department' => ['Electrical Engineer']],
            ['name' => 'Muhamad Anugrah Mahadika', 'email' => 'muhammadanugrah@technodrives.co.id', 'password' => 'anugrah123', 'department' => ['Electrical Engineer']],
            ['name' => 'Dhika Pramudya Agustin', 'email' => 'dhika.pramudya@technodrives.co.id', 'password' => 'dhika123', 'department' => ['Electrical Engineer']],
            ['name' => 'Aditya Abdi Santoso', 'email' => 'aditya.abdi@technodrives.co.id', 'password' => 'aditya123', 'department' => ['Electrical Engineer']],
            ['name' => 'Andrean Perdana Ramdani', 'email' => 'andrean.perdana@technodrives.co.id', 'password' => 'andrean123', 'department' => ['Electrical Engineer']],
            ['name' => 'Muftadiin', 'email' => 'muftadiin@technodrives.co.id', 'password' => 'muftadiin123', 'department' => ['Electrical Engineer']],
        ];

        foreach ($siteSubordinates as $row) {
            $emp = User::updateOrCreate(
                ['email' => $row['email']],
                [
                    'name' => $row['name'],
                    'password' => Hash::make($row['password']),
                    'role' => 'karyawan',
                    'manager_id' => $febi->id,
                    'department' => $row['department'],
                    'is_active' => true,
                ]
            );
            $emp->managers()->sync([$febi->id, $cezar->id]);
        }
    }
}

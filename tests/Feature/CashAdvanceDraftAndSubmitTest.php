<?php

namespace Tests\Feature;

use App\Models\CashAdvance;
use App\Models\SystemNotification;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CashAdvanceDraftAndSubmitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_karyawan_can_save_rab_as_draft_edit_and_submit(): void
    {
        $karyawan = User::where('email', 'karyawan@technodrives.co.id')->firstOrFail();
        $atasan = User::where('role', 'atasan')->where('is_active', true)->firstOrFail();

        $this->actingAs($karyawan);

        // 1. Simpan sebagai Draf (data belum lengkap)
        $draftResp = $this->post(route('cash-advances.store'), [
            'submit_action' => 'draft',
            'category' => 'operasional_kantor',
            'project_name' => 'Proyek Draf Karyawan',
            'items' => [
                [
                    'category' => 'material',
                    'item_name' => 'Kertas A4',
                    'quantity' => 2,
                    'unit' => 'rim',
                    'unit_price' => 50000,
                ],
            ],
        ]);

        $ca = CashAdvance::where('project_name', 'Proyek Draf Karyawan')->firstOrFail();
        $draftResp->assertRedirect(route('cash-advances.show', $ca));
        $this->assertEquals('DRAFT', $ca->status);
        $this->assertEquals(100000.00, (float) $ca->requested_amount);
        $this->assertFalse($karyawan->hasActiveLock());
        $this->assertEquals(0, SystemNotification::count());

        // 2. Atasan tidak boleh melihat draf milik karyawan
        $this->actingAs($atasan);
        $this->get(route('cash-advances.show', $ca))->assertStatus(403);

        // 3. Karyawan edit draf dan langsung submit
        $this->actingAs($karyawan);
        $this->get(route('cash-advances.edit', $ca))
            ->assertStatus(200)
            ->assertSee('Simpan Draf')
            ->assertSee('Submit Pengajuan CA');

        $submitResp = $this->put(route('cash-advances.update', $ca), [
            'submit_action' => 'submit',
            'category' => 'operasional_kantor',
            'atasan_id' => $atasan->id,
            'project_name' => 'Proyek Draf Karyawan Final',
            'due_date' => now()->addDays(7)->format('Y-m-d'),
            'purpose' => '<p>Pengadaan ATK kantor bulan ini</p>',
            'items' => [
                [
                    'category' => 'material',
                    'item_name' => 'Kertas A4',
                    'quantity' => 3,
                    'unit' => 'rim',
                    'unit_price' => 50000,
                ],
            ],
        ]);

        $submitResp->assertRedirect(route('cash-advances.show', $ca));
        $ca->refresh();
        $this->assertEquals('PENDING_APPROVAL', $ca->status);
        $this->assertEquals('Proyek Draf Karyawan Final', $ca->project_name);
        $this->assertEquals(150000.00, (float) $ca->requested_amount);
        $this->assertTrue(SystemNotification::where('user_id', $atasan->id)->exists());
    }

    public function test_atasan_can_save_rab_as_draft_and_submit_later(): void
    {
        $atasan = User::where('role', 'atasan')->where('is_active', true)->firstOrFail();
        $direktur = User::where('role', 'direktur')->where('is_active', true)->firstOrFail();

        $this->actingAs($atasan);

        // 1. Atasan simpan draf lengkap
        $this->post(route('cash-advances.store'), [
            'submit_action' => 'draft',
            'category' => 'kebutuhan_lapangan',
            'project_name' => 'Proyek Lapangan Atasan',
            'due_date' => now()->addDays(10)->format('Y-m-d'),
            'purpose' => '<p>Survei lokasi proyek baru</p>',
            'items' => [
                [
                    'category' => 'transport',
                    'item_name' => 'BBM Mobil Operasional',
                    'quantity' => 1,
                    'unit' => 'paket',
                    'unit_price' => 250000,
                ],
            ],
        ])->assertRedirect();

        $ca = CashAdvance::where('project_name', 'Proyek Lapangan Atasan')->firstOrFail();
        $this->assertEquals('DRAFT', $ca->status);
        $this->assertEquals(0, SystemNotification::where('user_id', $direktur->id)->count());

        // 2. Atasan submit draf dari halaman detail
        $this->post(route('cash-advances.submit', $ca))
            ->assertRedirect(route('cash-advances.show', $ca))
            ->assertSessionHas('success');

        $ca->refresh();
        $this->assertEquals('PENDING_APPROVAL', $ca->status);
        $this->assertTrue(SystemNotification::where('user_id', $direktur->id)->exists());
    }

    public function test_incomplete_draft_redirects_to_edit_when_submitted(): void
    {
        $karyawan = User::where('email', 'karyawan@technodrives.co.id')->firstOrFail();
        $this->actingAs($karyawan);

        $this->post(route('cash-advances.store'), [
            'submit_action' => 'draft',
            'project_name' => '',
            'items' => [],
        ]);

        $ca = CashAdvance::where('user_id', $karyawan->id)->where('status', 'DRAFT')->firstOrFail();

        $this->post(route('cash-advances.submit', $ca))
            ->assertRedirect(route('cash-advances.edit', $ca))
            ->assertSessionHas('error');

        $ca->refresh();
        $this->assertEquals('DRAFT', $ca->status);
    }
}

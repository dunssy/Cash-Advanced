<?php

namespace Tests\Feature;

use App\Models\SystemNotification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_view_only_their_notifications(): void
    {
        $user = User::factory()->create(['role' => 'karyawan']);
        $otherUser = User::factory()->create(['role' => 'karyawan']);

        SystemNotification::create([
            'user_id' => $user->id,
            'title' => 'Pengajuan disetujui',
            'message' => 'Cash advance siap dicairkan.',
            'type' => 'success',
            'is_read' => false,
            'created_at' => now(),
        ]);

        SystemNotification::create([
            'user_id' => $otherUser->id,
            'title' => 'Notifikasi pribadi pengguna lain',
            'message' => 'Informasi ini tidak boleh ditampilkan.',
            'type' => 'info',
            'is_read' => false,
            'created_at' => now(),
        ]);

        $response = $this->actingAs($user)->get(route('notifications.index'));

        $response->assertStatus(200);
        $response->assertSee('Pengajuan disetujui');
        $response->assertSee('Cash advance siap dicairkan.');
        $response->assertDontSee('Notifikasi pribadi pengguna lain');
        $response->assertDontSee('Informasi ini tidak boleh ditampilkan.');
    }
}

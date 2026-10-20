<?php

namespace Tests\Feature;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regresi keamanan: batas akses data admin vs user biasa.
 *
 * Temuan awal (20 Okt 2026):
 *  - Registrasi publik membuat user dengan role 'admin' (default kolom DB).
 *  - Route export/rekap hanya memakai middleware 'auth', sehingga user biasa
 *    bisa mengunduh data aset, tiket, dan form serah terima karyawan.
 */
class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registrasi_publik_tidak_menghasilkan_admin(): void
    {
        // Role default kolom harus 'user'; admin hanya diberikan eksplisit.
        $user = User::create([
            'name' => 'Pendaftar Baru',
            'email' => 'pendaftar@example.com',
            'password' => 'rahasia12345',
        ]);

        $this->assertSame('user', $user->fresh()->role);

        $this->assertNotSame(
            'admin',
            User::factory()->create()->fresh()->role,
            'User::factory() tanpa role eksplisit tidak boleh menjadi admin.'
        );
    }

    public function test_user_biasa_tidak_bisa_mengunduh_rekap_aset(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $this->actingAs($user)
            ->get('/admin/rekap-aset/excel')
            ->assertForbidden();

        $this->actingAs($user)
            ->get('/admin/rekap-aset/pdf')
            ->assertForbidden();
    }

    public function test_admin_dan_it_staff_bisa_mengunduh_rekap_aset(): void
    {
        foreach (['admin', 'it_staff'] as $role) {
            $user = User::factory()->create(['role' => $role]);

            $this->actingAs($user)
                ->get('/admin/rekap-aset/excel')
                ->assertOk();
        }
    }

    public function test_user_biasa_tidak_bisa_mencetak_tiket_orang_lain(): void
    {
        $pemilik = User::factory()->create(['role' => 'user']);
        $lain = User::factory()->create(['role' => 'user']);

        $ticket = Ticket::create([
            'ticket_number' => 'TCK/IT/2026/10/999',
            'reporter_name' => 'Orang Lain',
            'reporter_department' => 'IT',
            'subject' => 'Tes batas akses',
            'description' => 'Tes',
            'category' => 'hardware',
            'priority' => 'low',
            'status' => 'open',
            'scheduled_date' => now()->toDateString(),
            'created_by' => $pemilik->id,
        ]);

        $this->actingAs($lain)
            ->get("/admin/tickets/{$ticket->id}/pdf")
            ->assertForbidden();

        $this->actingAs($pemilik)
            ->get("/admin/tickets/{$ticket->id}/pdf")
            ->assertOk();
    }
}

<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Endpoint cron internal dipakai oleh Render Cron / cron-job.org / Cloud
 * Scheduler di lingkungan serverless (tidak ada cron di dalam container).
 *
 * Harus: menolak tanpa token, menolak token salah, menerima token benar,
 * dan mati total bila CRON_TOKEN tidak dikonfigurasi.
 */
class CronEndpointTest extends TestCase
{
    use RefreshDatabase;

    private function setToken(?string $token): void
    {
        config(['app.cron_token' => $token]);
    }

    public function test_tanpa_cron_token_endpoint_dinonaktifkan(): void
    {
        $this->setToken(null);

        $this->get('/internal/cron/sla')->assertNotFound();
        $this->get('/internal/cron/sla?token=apa-saja')->assertNotFound();
    }

    public function test_tanpa_token_ditolak_403(): void
    {
        $this->setToken('rahasia-cron');

        $this->get('/internal/cron/sla')->assertForbidden();
    }

    public function test_token_salah_ditolak_403(): void
    {
        $this->setToken('rahasia-cron');

        $this->get('/internal/cron/sla?token=token-palsu')->assertForbidden();
    }

    public function test_token_benar_lewat_query_diterima(): void
    {
        $this->setToken('rahasia-cron');

        $this->get('/internal/cron/sla?token=rahasia-cron')
            ->assertOk()
            ->assertSee('ok');
    }

    public function test_token_benar_lewat_header_diterima(): void
    {
        $this->setToken('rahasia-cron');

        $this->withHeader('X-Cron-Token', 'rahasia-cron')
            ->get('/internal/cron/sla')
            ->assertOk()
            ->assertSee('ok');
    }

    public function test_bisa_dipanggil_dengan_post(): void
    {
        $this->setToken('rahasia-cron');

        $this->post('/internal/cron/sla', [], ['X-Cron-Token' => 'rahasia-cron'])
            ->assertOk();
    }
}

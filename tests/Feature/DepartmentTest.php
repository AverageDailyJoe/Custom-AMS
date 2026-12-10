<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Master data departemen.
 *
 * Penting: tabel ini menggantikan teks bebas pada kolom department di banyak
 * tabel. Uji ini memastikan normalisasi, penghapusan yang aman, dan opsi
 * dropdown tetap memuat nilai lama.
 */
class DepartmentTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Buat aset minimal yang valid (tabel assets mewajibkan asset_model_id,
     * status, dan condition).
     */
    private function makeAsset(string $tag, string $department): void
    {
        $category = \DB::table('categories')->insertGetId([
            'name' => 'Kategori Uji',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $model = \DB::table('asset_models')->insertGetId([
            'name' => 'Model Uji',
            'category_id' => $category,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        \DB::table('assets')->insert([
            'asset_tag' => $tag,
            'asset_model_id' => $model,
            'department' => $department,
            'status' => 'in_stock',
            'condition' => 'bagus',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_bisa_membuat_departemen(): void
    {
        $dept = Department::create(['name' => 'FINANCE & ACCOUNTING', 'is_active' => true]);

        $this->assertDatabaseHas('departments', ['name' => 'FINANCE & ACCOUNTING']);
        $this->assertTrue($dept->is_active);
    }

    public function test_nama_departemen_unik(): void
    {
        Department::create(['name' => 'IT']);

        $this->expectException(\Illuminate\Database\QueryException::class);
        Department::create(['name' => 'IT']);
    }

    public function test_scope_active_hanya_mengambil_yang_aktif(): void
    {
        Department::create(['name' => 'AKTIF', 'is_active' => true]);
        Department::create(['name' => 'NONAKTIF', 'is_active' => false]);

        $names = Department::active()->pluck('name')->all();

        $this->assertContains('AKTIF', $names);
        $this->assertNotContains('NONAKTIF', $names);
    }

    public function test_opsi_dropdown_memuat_departemen_aktif(): void
    {
        Department::create(['name' => 'MARKETING', 'is_active' => true]);
        Department::create(['name' => 'NONAKTIF', 'is_active' => false]);

        $options = Department::options(includeExisting: false);

        $this->assertArrayHasKey('MARKETING', $options);
        $this->assertArrayNotHasKey('NONAKTIF', $options);
        $this->assertSame('MARKETING', $options['MARKETING']);
    }

    public function test_opsi_dropdown_menggabungkan_nilai_lama_dari_aset(): void
    {
        Department::create(['name' => 'IT']);

        // Nilai lama yang belum masuk master tetap harus bisa dipilih.
        $this->makeAsset('GTK-TEST-1', 'DEPARTEMEN LAMA');

        $options = Department::options();

        $this->assertArrayHasKey('IT', $options);
        $this->assertArrayHasKey('DEPARTEMEN LAMA', $options);
    }

    public function test_opsi_dropdown_tidak_duplikat_beda_huruf(): void
    {
        Department::create(['name' => 'MARKETING']);

        // Nilai lama di aset yang hanya beda huruf besar/kecil.
        $this->makeAsset('GTK-TEST-3', 'Marketing');

        $options = Department::options();

        $this->assertArrayHasKey('MARKETING', $options);
        $this->assertArrayNotHasKey('Marketing', $options, 'Nilai beda huruf harus dilebur ke master.');
    }

    public function test_is_used_menghitung_pemakaian(): void
    {
        $dept = Department::create(['name' => 'PRODUKSI']);

        $this->assertSame(0, $dept->isUsed());

        $this->makeAsset('GTK-TEST-2', 'PRODUKSI');

        $this->assertSame(1, $dept->isUsed());
    }

    public function test_halaman_departemen_dapat_diakses_admin(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get('/admin/departments')
            ->assertOk();
    }
}

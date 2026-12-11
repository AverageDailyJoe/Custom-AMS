<?php

namespace Tests\Feature;

use App\Models\BeritaAcara;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Berita Acara bisa mencatat lebih dari satu unit aset (mis. mutasi 2 unit
 * laptop). Data lama yang hanya punya satu unit harus tetap tampil benar.
 */
class BeritaAcaraAssetItemsTest extends TestCase
{
    use RefreshDatabase;

    private function make(array $attrs = []): BeritaAcara
    {
        return BeritaAcara::create(array_merge([
            'letter_number' => 'BA/IT/2026/12/001',
            'letter_date' => '2026-12-10',
            'category' => 'transfer_asset',
            'title' => 'Berita Acara IT',
            'party1_name' => 'Muhamad Farhan',
            'party2_name' => 'Budi',
            'description_points' => 'Poin uji.',
        ], $attrs));
    }

    public function test_menyimpan_banyak_unit_aset(): void
    {
        $ba = $this->make([
            'assets_items' => [
                ['asset_tag' => 'GTK-01', 'asset_name' => 'ThinkPad T480', 'quantity' => '1 Unit', 'completeness' => 'Laptop + Charger'],
                ['asset_tag' => 'GTK-02', 'asset_name' => 'ThinkPad T480', 'quantity' => '1 Unit', 'completeness' => 'Laptop + Charger'],
            ],
        ]);

        $ba->refresh();

        $this->assertCount(2, $ba->assetItems());
        $this->assertSame(2, $ba->totalUnits());
        $this->assertSame('GTK-02', $ba->assetItems()[1]['asset_tag']);
    }

    public function test_data_lama_tanpa_assets_items_tetap_tampil(): void
    {
        $ba = $this->make([
            'asset_tag' => 'GTK-LAMA-01',
            'asset_name' => 'HP ProBook 440',
            'quantity' => '1 Unit',
            'completeness' => '1 Unit Laptop + Charger',
        ]);

        $items = $ba->assetItems();

        $this->assertCount(1, $items);
        $this->assertSame('GTK-LAMA-01', $items[0]['asset_tag']);
        $this->assertSame('HP ProBook 440', $items[0]['asset_name']);
    }

    public function test_baris_kosong_diabaikan(): void
    {
        $ba = $this->make([
            'assets_items' => [
                ['asset_tag' => 'GTK-01', 'asset_name' => 'Laptop'],
                ['asset_tag' => '', 'asset_name' => ''],
                ['asset_tag' => null, 'asset_name' => null],
            ],
        ]);

        $this->assertCount(1, $ba->assetItems());
    }

    public function test_tanpa_aset_sama_sekali_mengembalikan_kosong(): void
    {
        $ba = $this->make();

        $this->assertSame([], $ba->assetItems());
        $this->assertSame(0, $ba->totalUnits());
    }

    public function test_pdf_menampilkan_semua_unit(): void
    {
        $ba = $this->make([
            'assets_items' => [
                ['asset_tag' => 'GTK-AA', 'asset_name' => 'Laptop A', 'quantity' => '1 Unit', 'completeness' => 'Charger'],
                ['asset_tag' => 'GTK-BB', 'asset_name' => 'Laptop B', 'quantity' => '1 Unit', 'completeness' => 'Charger'],
            ],
        ]);

        $html = view('pdf.berita-acara-form', ['beritaAcara' => $ba])->render();

        $this->assertStringContainsString('GTK-AA', $html);
        $this->assertStringContainsString('GTK-BB', $html);
        $this->assertStringContainsString('(2 Unit)', $html);
    }

    public function test_pdf_tanggal_format_dd_mm_yyyy(): void
    {
        $ba = $this->make(['letter_date' => '2026-12-10']);

        $html = view('pdf.berita-acara-form', ['beritaAcara' => $ba])->render();

        $this->assertStringContainsString('10/12/2026', $html);
        $this->assertStringNotContainsString('10/Des/2026', $html);
    }
}

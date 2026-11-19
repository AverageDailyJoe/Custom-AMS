# Catatan Keamanan & Tindakan

Kumpulan advisory yang pernah menyentuh infrastruktur AMS, beserta status dan
tindakan yang sudah dilakukan.

---

## 2026-11-19 — NGINX `ngx_http_v2_module`: CVE-2026-123633 & CVE-2026-123007

**Sumber:** F5 (vendor NGINX), dipublikasikan 18 Nov 2026 15:00 UTC
**Severity:** CVSS 4.0 **9.2 Critical** / CVSS 3.1 **8.1 High**
**Status di server:** ✅ **Tidak terpapar** (HTTP/2 dimatikan)

### Ringkasan

| CVE | Jenis | Dampak |
|---|---|---|
| **CVE-2026-123633** | Use-after-free (CWE-416) | DoS, atau RCE bila ASLR mati/bisa dilewati |
| **CVE-2026-123007** | Integer underflow + out-of-bounds write (CWE-191, CWE-787) | DoS (worker crash), korupsi memori, potensi RCE |

**Syarat terpapar:** nginx dikonfigurasi memakai **HTTP/2** untuk koneksi client.

Versi terpengaruh (NGINX Open Source):
- `1.31.0` – `< 1.31.9`
- `1.30.0` – `< 1.30.7`
- **`1.19.7` – `*`** ← semua versi sejak 1.19.7 (termasuk 1.28.3)

Versi aman: `1.31.9+` atau `1.30.7+`.

### Kondisi server kita saat advisory keluar

| Item | Nilai |
|---|---|
| Versi nginx | **1.28.3** (Ubuntu 26.04 LTS) → termasuk rentang terpengaruh |
| Modul `http_v2` terkompilasi | Ya (`--with-http_v2_module`) |
| **HTTP/2 di `gtkportal.my.id`** | **Tidak aktif** → aman |
| **HTTP/2 di `n8n.gtkportal.my.id`** | **Aktif (`http2 on;`)** → **terpapar** |
| ASLR | `randomize_va_space = 2` (penuh) → RCE jauh lebih sulit |
| Patch Ubuntu | **Belum tersedia** (status CVE: *Vulnerable* untuk 26.04) |

### Tindakan yang dilakukan

1. **`http2 on;` dinonaktifkan** pada `n8n.gtkportal.my.id`
   (`/etc/nginx/sites-available/n8n`, backup di `/var/backups/ams/n8n.nginx.*`).
2. Verifikasi tidak ada `http2`/`http3` aktif di seluruh konfigurasi.
3. Verifikasi ALPN tidak mengiklankan `h2` → Cloudflare tidak bisa memakai
   HTTP/2 ke origin.

### Verifikasi

```
nginx -T | grep -E "^\s*(http2|http3)\s+on"   -> (kosong)
openssl s_client -alpn h2 ...                  -> "No ALPN negotiated"
cat /proc/sys/kernel/randomize_va_space        -> 2
https://gtkportal.my.id/up                     -> 200
https://n8n.gtkportal.my.id/                   -> 401 (normal)
```

### Dampak ke pengguna

**Tidak ada.** HTTP/2 hanya optimasi (multiplexing). n8n dipakai satu orang
sebagai editor automation — selisih performa tidak terasa. Situs utama memang
sudah tanpa HTTP/2 sejak awal.

### Sisa pekerjaan

- [ ] **Pantau patch Ubuntu.** Setelah `nginx` 1.28.3-2ubuntu1.13+ (atau lebih
      baru) tersedia, `apt upgrade` lalu HTTP/2 boleh diaktifkan kembali.
      Cek: `apt list --upgradable | grep nginx`
- [ ] Bila HTTP/2 diaktifkan lagi sebelum patch tersedia, pastikan
      `worker_connections` cukup tinggi (CVE-2026-123633 butuh kondisi
      "low on worker_connections") — tetapi **jangan** diandalkan sebagai
      mitigasi tunggal.

### Catatan

- `--with-http_v3_module` juga terkompilasi, tetapi **tidak diaktifkan**
  (tidak ada `listen 443 quic` / `http3 on`). Kedua CVE ini khusus modul
  `ngx_http_v2_module`, jadi HTTP/3 tidak relevan.
- Tidak ada nginx lain di dalam container (`n8n_automation`, `wireguard_vpn`
  tidak memakai nginx).
- CISA SSVC saat publikasi: `Exploitation: none`, `Automatable: no` — belum ada
  eksploitasi otomatis di alam liar pada saat pencatatan ini.

### Referensi

- CVE record: https://www.cve.org/CVERecord?id=CVE-2026-123633
- CVE record: https://www.cve.org/CVERecord?id=CVE-2026-123007
- Advisory F5: https://my.f5.com/manage/s/article/K000163928
- Advisory F5: https://my.f5.com/manage/s/article/K000163926
- Ubuntu: https://ubuntu.com/security/CVE-2026-123633
- Analisis Wiz: https://www.wiz.io/blog/nginx-http2-rce-vulnerabilities
- Rapid7: https://www.rapid7.com/blog/post/ve-cve-2026-123007-critical-nginx-http-2-integer-underflow-leads-to-rce-fixed/
- Patch upstream: `0c87dd1`, `2df48a5`, `b89c410` (nginx/nginx)

---

## 2026-11-19 — `apt upgrade` rutin

**Hasil:** 21 dari 28 paket ter-upgrade. Tidak ada security update tertunda
setelahnya (`apt-get -s upgrade | grep security` = 0).

| Paket | Sebelum | Sesudah |
|---|---|---|
| php8.5 (12 paket: fpm, cli, common, gd, intl, pgsql, dll) | 8.5.12-1 | **8.5.12-3** |
| libgd3 | — | ter-upgrade |
| docker-ce, containerd.io, buildx, compose | — | ter-upgrade |
| fwupd, libfwupd3 | — | ter-upgrade |

### Paket yang sengaja tertinggal (7)

`distro-info`, `fwupd`, `libfwupd3`, `python3-distro-info`,
`python3-software-properties`, `snapd`, `software-properties-common`

**Alasan:** phased updates Ubuntu (dirilis bertahap) — **bukan** masalah keamanan.
Tidak ada satu pun berlabel *security*. Akan terpasang sendiri dalam beberapa hari.

### Status setelah upgrade

| Item | Nilai |
|---|---|
| PHP | 8.5.12-3 (Sury) |
| nginx | 1.28.3 — **patch CVE-2026-123633/123007 belum tersedia** |
| Kernel berjalan | 7.0.0-43-generic (= versi terpasang terbaru) |
| Security update tertunda | **0** |
| `unattended-upgrades` | aktif |
| nginx / php-fpm / postgresql / cron / docker | aktif |
| `gtkportal.my.id/up` | 200 |
| `n8n.gtkportal.my.id` | 401 (normal) |
| Mitigasi http2 | tetap aktif (0 listener http2) |

### ⚠️ Reboot tertunda (dari 14 Nov)

`/var/run/reboot-required` dipicu oleh **libc6** yang di-upgrade 14 Nov 2026
(bukan oleh upgrade hari ini). Sudah 5 hari tertunda.

- **Risiko rendah**: service utama sudah di-restart saat upgrade
- **Disarankan reboot** saat ada jendela maintenance, agar semua proses
  memakai libc baru
- Tidak mendesak: tidak ada security update yang menunggu reboot

---

## 2026-11-18 — Sertifikat Let's Encrypt kedaluwarsa (HTTP 526)

Lihat detail di [TODO_ServerlessMigration.md](TODO_ServerlessMigration.md)
bagian 13. Ringkas: sertifikat LE kedaluwarsa karena renewal gagal (port 80
me-redirect ACME challenge). Solusi: beralih ke Cloudflare Origin Certificate
(berlaku s/d 2041) + perbaikan blok port 80.

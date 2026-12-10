# AI Handoff & Context Guide (`football-games`)

Dokumen ini dibuat khusus agar **AI coding assistant berikutnya** (Claude, Gemini, Cursor, GitHub Copilot, dll.) dapat langsung memahami seluruh konteks proyek tanpa kehilangan keputusan desain dari sesi sebelumnya.

---

## 1. Tujuan & Batasan Keras Proyek
1. **Stack Wajib:** PHP 8+ Native (tanpa framework berat agar jalan langsung di Laragon/XAMPP/shared hosting), Vanilla JavaScript, HTML5/CSS3/SVG, dan MySQL/MariaDB.
2. **NO DUMMY DATA:** Pemilik proyek secara tegas menolak data pemain *dummy* buatan sendiri. Seluruh data harus bersumber dari dataset nyata (Kaggle Transfermarkt CSV + Wikidata SPARQL CSV + opsional Cron API-Football / Sportmonks).
3. **Server-Side Authority:** Validasi jawaban dan algoritma penyebaran petak (BFS) WAJIB berjalan di sisi server (`api/validate_move.php`), bukan di JavaScript klien, agar kunci jawaban tidak bisa dilihat dari DevTools.
4. **Tidak Menembak API Eksternal saat Gameplay:** Semua pencarian *autocomplete* dan validasi membaca database MySQL lokal demi latensi < 50 ms dan bebas *rate-limit*.

---

## 2. Keputusan Desain & Aturan Game yang Sudah Dikunci

### Football Hexagon — Possession Battle
* **Bentuk Papan:** 31 petak heksagon *pointy-top*, 7 baris berpola `4-5-4-5-4-5-4` (indeks `0..30`).
* **Geometri Tetangga (Adjacency Invariant):**
  * Baris genap (`r = 0, 2, 4, 6`, panjang 4) digeser ke kanan `+0.5` lebar heksagon:
    * Tetangga: `(r, c-1)`, `(r, c+1)`, `(r-1, c)`, `(r-1, c+1)`, `(r+1, c)`, `(r+1, c+1)`.
  * Baris ganjil (`r = 1, 3, 5`, panjang 5) tidak digeser:
    * Tetangga: `(r, c-1)`, `(r, c+1)`, `(r-1, c-1)`, `(r-1, c)`, `(r+1, c-1)`, `(r+1, c)`.
  * Implementasi sinkron di `config/helpers.php::get_hex_board_layout()` dan `assets/js/hexagon.js::renderBoard()`. **Jangan ubah salah satu tanpa mengubah keduanya.**
* **Mekanisme Klaim:** Pemain klik 1 petak target → tebak 1 pemain bola → jika cocok, klaim petak target + BFS *flood-fill* menyebar ke petak tetangga yang bersinggungan sisi yang juga cocok dengan pemain bola yang sama.
* **Skor & Possession:** Skor = jumlah petak yang dikuasai (`BLUES` vs `REDS`). Bar possession = persentase rasio petak dikuasai.
* **Konfigurasi Default (`.env`):**
  * `HEX_SPREAD_MODE=flood_fill` (bisa diubah ke `one_layer`)
  * `HEX_ALLOW_STEAL=false` (bisa diubah ke `true`)

### Football Tic Tac Toe (3×3)
* 3 kriteria baris × 3 kriteria kolom; `api/generate_board.php` memastikan setiap 9 kotak irisan punya minimal 2 pemain valid di DB.
* Mendukung mode `pvp` (X vs O) dan `solo` (9 kotak, 3 nyawa).

---

## 3. Struktur Kriteria Terpadu (JSON Contract)
Semua kriteria (baik di Hexagon maupun Tic Tac Toe) mengikuti format seragam:
```json
{
  "type": "club | country | confederation | manager | league | achievement",
  "id": 12,
  "code": "UEFA",
  "label": "Managed by José Mourinho",
  "short_label": "José Mourinho",
  "sublabel": "Manager",
  "icon_type": "jersey | flag | manager | league | trophy"
}
```
Evaluator tunggal ada di `config/helpers.php::player_matches_criterion()`. Jika ingin menambah jenis kriteria baru (misal: `birth_decade`, `position`, atau `played_together`), cukup tambahkan 1 `case` di `player_matches_criterion()`, 1 cabang di `criterion_player_subquery()`, dan 1 query pool di `api/generate_board.php::fetch_criteria_pools()`.

---

## 4. Perbaikan Bug yang Sudah Diselesaikan di Versi Ini
* `config/env.php`: Sudah memperbaiki bug parse error tanda kutip menjadi `$val = trim($val, '"' . "'");`.
* `cron/sync_api_football.php` & `cron/sync_sportmonks.php`: Sudah memperbaiki literal newline di dalam `exit("...\n");`.
* `.gitignore`: Sudah dikonfigurasi agar `.env` dan file CSV besar di `data/` aman tidak ikut ter-commit ke GitHub.

---

## 5. Peta Cepat File untuk Tugas Umum
| Jika User Meminta... | Edit File Ini |
| :--- | :--- |
| Ubah aturan spread 1 lapis / bisa curi petak lawan | `.env` (`HEX_SPREAD_MODE`, `HEX_ALLOW_STEAL`) atau `api/validate_move.php` |
| Tambah ikon/logo klub, foto pelatih, atau bendera SVG pada petak Hex | `assets/js/hexagon.js` (`renderBoard`) & `api/generate_board.php` |
| Optimasi atau ubah logika impor CSV Transfermarkt/Wikidata | `scripts/import_all.php` |
| Tambah fitur Daily Challenge / Leaderboard | `sql/schema.sql` (`daily_challenges`) + endpoint baru di `api/` |
| Tambah mode lawan Bot/AI lokal | `assets/js/hexagon.js` / `assets/js/tictactoe.js` + endpoint hint di `api/` |

# ⚽ Football Trivia Arena — Hexagon Possession Battle & Tic Tac Toe

Aplikasi web trivia strategi sepak bola berbasis **PHP Native (REST API)**, **Vanilla JavaScript (HTML5/CSS3/SVG)**, dan **MySQL/MariaDB**. Kedua mode permainan berbagi satu basis data relasional teroptimasi yang dirancang untuk menampung **puluhan hingga ratusan ribu pemain sepak bola nyata** (pemain aktif maupun legenda) dari dataset **Transfermarkt (Kaggle)** dan **Wikidata**, serta siap diperbarui berkala lewat **API-Football / Sportmonks**.

> **Catatan untuk AI Coding Assistant / Developer Selanjutnya:**  
> Bacalah juga file [`AI_HANDOFF.md`](./AI_HANDOFF.md) untuk ringkasan cepat arsitektur, kontrak API, aturan bisnis terkunci, dan daftar pengembangan berikutnya sebelum memodifikasi kode.

---

## 1. Mode Permainan & Aturan Main

### A. Football Hexagon — Possession Battle (31 Petak)
Permainan strategi 2 pemain (**BLUES** vs **REDS**) pada papan heksagonal *pointy-top* 7 baris berpola **4–5–4–5–4–5–4** (total 31 petak).

* **HUD Arena:** Menampilkan indikator giliran (titik hijau), *countdown timer* per tim (default 45 detik), skor gol tengah (`BLUES - REDS`), dan bar **POSSESSION (%)** yang bergeser dinamis mengikuti rasio penguasaan petak:
  $$\text{Possession Blues} = \frac{\text{Hexa Blues}}{\text{Hexa Blues} + \text{Hexa Reds}} \times 100\%$$
* **5 Kategori Kriteria Petak:**
  1. **Klub** (`club`) — ikon jersey 👕
  2. **Negara & Konfederasi FIFA** (`country`, `confederation`) — ikon bendera 🏳️ (misal: IRL, SCO, POR, CONCACAF, UEFA)
  3. **Pelatih** (`manager`) — ikon pelatih 👔 (*"Managed by Mourinho, Guardiola, Wenger..."*)
  4. **Liga Domestik** (`league`) — ikon stadion 🏟️ (*Premier League, La Liga, Turkish Super Lig, dll.*)
  5. **Trofi & Penghargaan Mayor** (`achievement`) — ikon piala 🏆 (*UCL, World Cup, Euro, Ballon d'Or, dll.*)
* **Mekanisme Klaim & Sebaran Berantai (*Flood-Fill BFS*):**
  1. Pemain aktif mengklik **1 petak target** lalu memilih nama pemain bola melalui *live autocomplete*.
  2. Backend (`api/validate_move.php`) memvalidasi kecocokan pemain bola tersebut. Jika salah, giliran langsung berpindah ke lawan.
  3. Jika benar, petak target langsung diklaim, lalu algoritma **Breadth-First Search (BFS)** memeriksa 6 sisi tetangga yang bersinggungan secara geometris. Setiap petak tetangga netral yang kriterianya **juga dipenuhi oleh pemain bola yang sama** otomatis ikut terklaim secara berantai (*flood-fill*).
* **Aturan Skor & Anti-Spam:**
  * Skor masing-masing tim adalah **total jumlah petak heksagon** yang dikuasai (maksimal 31 petak).
  * Satu nama pemain bola hanya boleh dipakai **1 kali** dalam satu pertandingan.
  * Default aturan (dapat diubah di `.env`): `HEX_SPREAD_MODE=flood_fill` (opsi lain: `one_layer`) dan `HEX_ALLOW_STEAL=false` (opsi lain: `true` agar bisa merebut petak lawan).

### B. Football Tic Tac Toe (Grid 3×3)
* Papan 3 kriteria baris × 3 kriteria kolom dengan jaminan **100% solvable** (generator mengecek minimal 2 pemain valid di setiap irisan kotak sebelum mengirim papan).
* Mendukung **2 Player (X vs O)** lokal dengan timer 30 detik per giliran dan **Solo Mode** (isi penuh 9 kotak dengan batas 3 nyawa).
* Menampilkan skor **Rarity (%)** berdasarkan popularitas pemain yang ditebak.

---

## 2. Arsitektur & Struktur Folder

Seluruh validasi jawaban dan generasi papan dijalankan di **sisi server (PHP)** agar kunci jawaban tidak dapat diintip lewat *Inspect Element* browser.

```text
football-games/
├── README.md                      # Dokumentasi utama proyek & panduan GitHub
├── AI_HANDOFF.md                  # Konteks teknis ringkas untuk AI developer selanjutnya
├── .gitignore                     # Mengabaikan .env dan file CSV berukuran besar
├── .env.example                   # Template konfigurasi DB, aturan game, & API Key
├── index.php                      # Halaman utama (Hexagon Battle & Tic Tac Toe)
├── config/
│   ├── env.php                    # Loader file .env tanpa dependensi Composer
│   ├── database.php               # Koneksi singleton PDO MySQL (UTF8MB4)
│   └── helpers.php                # Normalisasi nama aksen, pemetaan konfederasi, graf 31-hex, evaluator kriteria
├── sql/
│   └── schema.sql                 # Skema lengkap 11 tabel MySQL + indexing skala 100k+ pemain
├── api/
│   ├── generate_board.php         # GET  ?game=hexagon|tictactoe — Generator papan solvable
│   ├── search_player.php          # GET  ?q=kaka&limit=12        — Autocomplete cepat (<50ms)
│   ├── validate_move.php          # POST JSON                    — Validasi jawaban & BFS spread
│   └── stats.php                  # GET                          — Cek kesiapan & jumlah data DB
├── assets/
│   ├── css/style.css              # UI tema gelap arena sepak bola, HUD, SVG hex, & grid 3x3
│   └── js/
│       ├── api.js                 # Wrapper Fetch API & helper ikon kategori
│       ├── hexagon.js             # State & render SVG papan 31-petak + animasi spread per gelombang
│       ├── tictactoe.js           # State & aturan Tic Tac Toe (PvP & Solo)
│       └── app.js                 # Tab switcher, modal autocomplete (debounce 250ms)
├── scripts/
│   ├── import_all.php             # Pipeline ETL 8 tahap untuk impor 7 file CSV asli ke MySQL
│   └── evaluate_system.php        # Pengujian & diagnostik otomatis database + geometri papan
├── cron/
│   ├── sync_api_football.php      # Cron sinkronisasi transfer berkala via API-Football v3
│   └── sync_sportmonks.php        # Cron sinkronisasi transfer berkala via Sportmonks v3
└── data/
    ├── .gitkeep                   # Menjaga folder data/ tetap tersimpan di Git
    └── DATA_SOURCES.md            # Link dataset Kaggle & 3 query SPARQL Wikidata
```

---

## 3. Skema Database (11 Tabel Relasional MySQL)

Didesain di `sql/schema.sql` dengan *character set* `utf8mb4_unicode_ci` dan indeks gabungan (`composite index` + `FULLTEXT`) agar kueri tetap di bawah 50 ms meski menampung 100.000+ pemain:

| # | Tabel | Fungsi Utama |
| :-: | :--- | :--- |
| 1 | `leagues` | Daftar liga domestik & kompetisi (dari `competitions.csv`) |
| 2 | `teams` | Daftar klub (`club`) dan negara (`country`) beserta kode konfederasi FIFA |
| 3 | `players` | Profil pemain, `normalized_name` (tanpa aksen), tahun lahir, popularitas, dan ID lintas sumber |
| 4 | `player_teams` | Relasi Many-to-Many riwayat klub pemain (`start_year` – `end_year`) |
| 5 | `managers` | Daftar pelatih sepak bola |
| 6 | `manager_teams` | Masa jabatan pelatih di setiap klub (dari `wikidata_managers.csv`) |
| 7 | `player_managers` | Relasi pemain pernah dilatih pelatih X (dibangun otomatis dari overlap tahun di klub yang sama) |
| 8 | `achievements` | Daftar trofi & penghargaan mayor (individu, klub, internasional) |
| 9 | `player_achievements` | Relasi Many-to-Many pemain & perolehan trofi |
| 10 | `daily_challenges` | Penyimpanan papan tantangan harian seragam (opsional) |
| 11 | `etl_sync_logs` | Log riwayat eksekusi impor ETL & sinkronisasi Cron API |

---

## 4. Kontrak REST API (PHP Backend)

| Endpoint | Method | Parameter / Payload | Respons Utama |
| :--- | :---: | :--- | :--- |
| `/api/stats.php` | `GET` | — | Status kesiapan DB, jumlah baris per tabel, & konfigurasi aturan Hexagon |
| `/api/generate_board.php` | `GET` | `?game=hexagon` atau `?game=tictactoe` | JSON papan (31 petak lengkap dengan daftar `neighbors` atau 3 baris × 3 kolom solvable) |
| `/api/search_player.php` | `GET` | `?q=mbappe&limit=10` | Daftar pemain (nama, negara, tahun lahir, posisi) diurutkan berdasarkan kecocokan prefix & popularitas |
| `/api/validate_move.php` | `POST` | JSON `{game, player_id, ...}` | Status `valid: true/false`, `claimed_tiles`, `spread_waves` (untuk Hexagon), `rarity_score`, dan profil pemain |

---

## 5. Panduan Instalasi Lokal (Laragon / XAMPP)

### Prasyarat
* **PHP 8.1+** (ekstensi aktif: `pdo_mysql`, `curl`, `mbstring`)
* **MySQL 8.0+ / MariaDB 10.4+** (ruang kosong disarankan 200–500 MB untuk dataset penuh)
* **Laragon** (`C:\laragon\www\football-games`) atau **XAMPP** (`C:\xampp\htdocs\football-games`)

### Langkah Pemasangan
1. **Salin konfigurasi environment:**
   ```bash
   cp .env.example .env
   ```
   Sesuaikan `DB_USER` dan `DB_PASS` di `.env` jika MySQL lokal memakai password.
2. **Impor skema database (`sql/schema.sql`):**
   * **Via Terminal / Shell:**
     ```bash
     mysql -u root < sql/schema.sql
     ```
   * **Atau via phpMyAdmin / HeidiSQL:** Buka tab **Import**, pilih `sql/schema.sql`, lalu jalankan. Database `football_games` beserta 11 tabelnya akan otomatis terbuat.
3. **Siapkan 7 file CSV data asli di folder `data/`:**
   Ikuti petunjuk di [`data/DATA_SOURCES.md`](./data/DATA_SOURCES.md) untuk meletakkan:
   * `competitions.csv`, `clubs.csv`, `players.csv`, `transfers.csv` (Kaggle Transfermarkt)
   * `wikidata_teams.csv`, `wikidata_awards.csv`, `wikidata_managers.csv` (Wikidata SPARQL)
4. **Jalankan Pipeline ETL Impor Data:**
   ```bash
   php scripts/import_all.php --dir=./data
   ```
5. **Jalankan Evaluasi Otomatis:**
   ```bash
   php scripts/evaluate_system.php
   ```
   Pastikan pengecekan berstatus `[PASS]`.
6. **Buka di Browser:**
   ```text
   http://localhost/football-games/
   ```

---

## 6. Panduan Push ke GitHub

File `.gitignore` sudah disiapkan agar kredensial `.env` dan file CSV berukuran ratusan MB **tidak ikut terunggah** ke GitHub.

```bash
cd football-games
git init
git add .
git commit -m "Initial commit: Football Hexagon Battle & Tic Tac Toe (PHP + JS + MySQL)"
git branch -M main
git remote add origin https://github.com/USERNAME_KAMU/football-games.git
git push -u origin main
```

---

## 7. Roadmap Pengembangan Selanjutnya

* [ ] Integrasi **Daily Challenge** menggunakan tabel `daily_challenges` agar papan harian seragam untuk semua pemain.
* [ ] Halaman **Leaderboard & Match History** untuk mencatat kemenangan dan *rarity score* tertinggi.
* [ ] Mode **Online Multiplayer (Room Code)** via polling ringan / WebSocket PHP.
* [ ] Cache logo klub/bendera lokal atau fallback SVG badge agar tampilan petak makin tajam.
* [ ] Penambahan filter tingkat kesulitan papan (Easy / Normal / Legend) berbasis `popularity_score`.

# Panduan Sumber Data Asli (Kaggle Transfermarkt + Wikidata)

Proyek ini **tidak menggunakan data dummy buatan sendiri**. Seluruh data pemain, klub, liga, pelatih, dan trofi berasal dari dataset asli yang diimpor ke MySQL lokal melalui `scripts/import_all.php`.

Letakkan **7 file CSV** di bawah ini langsung di dalam folder `data/` sebelum menjalankan proses impor.

---

## 1. File dari Kaggle (Dataset Transfermarkt)

Unduh dataset **[Football Data from Transfermarkt (oleh David Cariboo)](https://www.kaggle.com/datasets/davidcariboo/player-scores)** lalu salin 4 file CSV berikut ke folder `data/`:

1. `competitions.csv` — Daftar liga & kompetisi (Premier League, La Liga, Super Lig, Serie A, dll.)
2. `clubs.csv` — Daftar klub dan relasinya ke liga domestik
3. `players.csv` — Profil pemain (nama, tahun lahir, kewarganegaraan, posisi, foto, nilai pasar)
4. `transfers.csv` — Riwayat perpindahan klub pemain (dari awal hingga akhir karier)

---

## 2. File dari Wikidata (SPARQL Query — Legenda, Trofi, & Pelatih)

Buka **[https://query.wikidata.org/](https://query.wikidata.org/)**, jalankan ketiga query di bawah ini satu per satu, klik **Download → CSV**, lalu simpan ke folder `data/` dengan nama file persis seperti berikut:

### A. `wikidata_teams.csv` (Riwayat Klub Legenda & Bintang)
```sparql
SELECT ?player ?playerLabel ?birthDate ?countryLabel ?teamLabel ?startDate ?endDate ?image ?sitelinks WHERE {
  ?player wdt:P106 wd:Q937857 ;
          wikibase:sitelinks ?sitelinks .
  FILTER(?sitelinks >= 50)
  OPTIONAL { ?player wdt:P569 ?birthDate . }
  OPTIONAL { ?player wdt:P27 ?country . }
  OPTIONAL { ?player wdt:P18 ?image . }
  ?player p:P54 ?teamStmt .
  ?teamStmt ps:P54 ?team .
  OPTIONAL { ?teamStmt pq:P580 ?startDate . }
  OPTIONAL { ?teamStmt pq:P582 ?endDate . }
  SERVICE wikibase:label { bd:serviceParam wikibase:language "en". }
}
```
> *Tips:* Jika eksekusi cepat (< 15 detik), nilai `50` dapat diturunkan menjadi `35` untuk cakupan legenda yang lebih luas.

### B. `wikidata_awards.csv` (Trofi & Penghargaan Mayor)
```sparql
SELECT ?player ?playerLabel ?awardLabel WHERE {
  ?player wdt:P106 wd:Q937857 ;
          wikibase:sitelinks ?sitelinks ;
          wdt:P166 ?award .
  FILTER(?sitelinks >= 50)
  SERVICE wikibase:label { bd:serviceParam wikibase:language "en". }
}
```

### C. `wikidata_managers.csv` (Masa Jabatan Pelatih per Klub)
```sparql
SELECT ?manager ?managerLabel ?teamLabel ?startDate ?endDate WHERE {
  ?manager wdt:P106 wd:Q628099 ;
           wikibase:sitelinks ?sitelinks ;
           p:P6087 ?stmt .
  FILTER(?sitelinks >= 40)
  ?stmt ps:P6087 ?team .
  OPTIONAL { ?stmt pq:P580 ?startDate . }
  OPTIONAL { ?stmt pq:P582 ?endDate . }
  SERVICE wikibase:label { bd:serviceParam wikibase:language "en". }
}
```
> Skrip ETL akan otomatis mencocokkan irisan tahun bermain pemain di klub `X` dengan masa jabatan pelatih di klub `X` untuk mengisi tabel `player_managers`.

---

## 3. Menjalankan Impor

Setelah ke-7 file berada di `data/`:
```bash
php scripts/import_all.php --dir=./data
php scripts/evaluate_system.php
```

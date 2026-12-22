-- Tugas 3. Rekap pengajuan yang disetujui per ruangan pada 2026.
-- SQLite mencocokkan ruangan dan status, lalu menelusuri rentang tanggal.
CREATE INDEX IF NOT EXISTS idx_pengajuan_ruangan_status_tanggal
    ON pengajuan_ruangans (ruangan_id, status, tanggal);

-- Filter di ON mempertahankan semua ruangan. COUNT(p.id) bernilai 0 jika tidak ada pasangan.
SELECT r.nama_ruangan, COUNT(p.id) AS total_dipinjam
FROM ruangans AS r
LEFT JOIN pengajuan_ruangans AS p
    ON p.ruangan_id = r.id
   AND p.status = 'disetujui'
   AND p.tanggal >= '2026-01-01'
   AND p.tanggal < '2027-01-01'
GROUP BY r.id, r.nama_ruangan;

-- Periksa apakah SQLite memakai indeks untuk mencari pengajuan tiap ruangan.
EXPLAIN QUERY PLAN
SELECT r.nama_ruangan, COUNT(p.id) AS total_dipinjam
FROM ruangans AS r
LEFT JOIN pengajuan_ruangans AS p
    ON p.ruangan_id = r.id
   AND p.status = 'disetujui'
   AND p.tanggal >= '2026-01-01'
   AND p.tanggal < '2027-01-01'
GROUP BY r.id, r.nama_ruangan;

-- Hasil uji SQLite 3.53.1 dengan 10 ruangan dan 3.600 pengajuan:
-- SCAN r
-- SEARCH p USING COVERING INDEX idx_pengajuan_ruangan_status_tanggal (ruangan_id=? AND status=? AND tanggal>? AND tanggal<?) LEFT-JOIN

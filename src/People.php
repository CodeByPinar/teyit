<?php
declare(strict_types=1);

namespace Teyit;

/**
 * Kişiler: personel listesi (CSV) ya da dizin (LDAP) eşitlemesi.
 *
 * Satır biçimi (kaynaktan bağımsız):
 *   username, email, name, title, department, employee_no, status, left_on,
 *   manager (yöneticinin kullanıcı adı, e-postası, sicili ya da dizin DN'i),
 *   external_id (dizin DN'i)
 */
final class People
{
    /** CSV başlık eşanlamlıları → alan. */
    public const CSV_COLUMNS = [
        'username'    => ['kullanici_adi', 'kullanıcı adı', 'kullanici adi', 'kullanıcı_adı', 'username', 'samaccountname', 'login', 'hesap'],
        'email'       => ['eposta', 'e-posta', 'email', 'e-mail', 'mail'],
        'name'        => ['ad_soyad', 'ad soyad', 'adsoyad', 'ad', 'isim', 'name', 'displayname', 'tam ad'],
        'title'       => ['unvan', 'ünvan', 'görev', 'gorev', 'title', 'pozisyon'],
        'department'  => ['birim', 'departman', 'bölüm', 'bolum', 'department'],
        'employee_no' => ['sicil', 'sicil_no', 'sicil no', 'personel_no', 'employee_no', 'employeeid'],
        'manager'     => ['yonetici', 'yönetici', 'amir', 'manager', 'yonetici_eposta', 'yönetici e-posta', 'yonetici_kullanici'],
        'status'      => ['durum', 'status', 'calisiyor', 'çalışıyor'],
        'left_on'     => ['ayrilis', 'ayrılış', 'ayrilis_tarihi', 'ayrılış tarihi', 'cikis_tarihi', 'çıkış tarihi', 'left_on'],
    ];

    /** CSV satırlarını ortak biçime çevirir. Ad ve (kullanıcı adı ya da e-posta) zorunlu. */
    public static function fromCsv(array $rows): array
    {
        if ($rows === []) {
            throw new \DomainException('Dosyada başlık satırından sonra kayıt yok.');
        }
        $map = self::columnMap(array_keys($rows[0]), self::CSV_COLUMNS);
        if (!isset($map['name']) || (!isset($map['username']) && !isset($map['email']))) {
            throw new \DomainException('Kişi dosyasında en az "ad_soyad" ve "kullanici_adi" ya da "eposta" sütunu olmalı. Bulunan sütunlar: ' . implode(', ', array_keys($rows[0])));
        }
        $out = [];
        foreach ($rows as $i => $r) {
            $row = [];
            foreach ($map as $field => $col) {
                $row[$field] = trim((string) ($r[$col] ?? ''));
            }
            if (($row['name'] ?? '') === '' && ($row['username'] ?? '') === '' && ($row['email'] ?? '') === '') {
                continue; // boş satır
            }
            if (($row['name'] ?? '') === '') {
                throw new \DomainException('Satır ' . ($i + 2) . ': ad soyad boş.');
            }
            if (($row['username'] ?? '') === '' && ($row['email'] ?? '') === '') {
                throw new \DomainException('Satır ' . ($i + 2) . ': kullanıcı adı ya da e-posta gerekli.');
            }
            if (($row['email'] ?? '') !== '' && !filter_var($row['email'], FILTER_VALIDATE_EMAIL)) {
                throw new \DomainException('Satır ' . ($i + 2) . ': geçersiz e-posta: ' . $row['email']);
            }
            $out[] = $row;
        }
        return $out;
    }

    /** Başlıklardan alan → sütun adı haritası. */
    public static function columnMap(array $headers, array $aliases): array
    {
        $norm = static fn (string $h) => str_replace([' ', '-'], '_', mb_strtolower(trim($h)));
        $byNorm = [];
        foreach ($headers as $h) {
            $byNorm[$norm((string) $h)] = (string) $h;
        }
        $map = [];
        foreach ($aliases as $field => $names) {
            foreach ($names as $n) {
                if (isset($byNorm[$norm($n)])) {
                    $map[$field] = $byNorm[$norm($n)];
                    break;
                }
            }
        }
        return $map;
    }

    /**
     * Kişileri eşitler. $full: kaynak tüm personeli kapsıyor; bu kaynaktan gelip
     * listede olmayan kişiler "ayrıldı" (CSV) ya da "hesabı kapalı" (LDAP) olur.
     * $dryRun: değişiklikleri geri alır, yalnızca sonucu döndürür.
     */
    public static function sync(array $rows, string $source, bool $full, ?string $fileName = null, ?string $sha = null, bool $dryRun = false): array
    {
        try {
            return Db::tx(static function () use ($rows, $source, $full, $fileName, $sha, $dryRun) {
                $r = self::apply($rows, $source, $full, $fileName, $sha);
                if ($dryRun) {
                    throw new Preview($r);
                }
                return $r;
            });
        } catch (Preview $p) {
            return $p->result;
        }
    }

    private static function apply(array $rows, string $source, bool $full, ?string $fileName, ?string $sha): array
    {
        if ($sha !== null && Db::value("SELECT code FROM imports WHERE kind = 'people' AND file_sha256 = ?", [$sha])) {
            throw new \DomainException('Bu dosya daha önce yüklendi: ' . Db::value("SELECT code FROM imports WHERE kind = 'people' AND file_sha256 = ?", [$sha]));
        }
        $code = Seq::next('KSL');
        $importId = Db::insert('INSERT INTO imports (code, kind, source, file_name, file_sha256, full_snapshot, row_count, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$code, 'people', $source, $fileName, $sha, (int) $full, count($rows), Auth::id()]);

        $all = Db::all('SELECT * FROM people');
        $idx = self::index($all);
        $seen = [];
        $added = $changed = 0;
        $statusChanges = [];
        $managerRefs = [];

        foreach ($rows as $row) {
            $username = str_or_null($row['username'] ?? null, 120);
            $email = str_or_null(Teyit::norm($row['email'] ?? null), 190);
            $ext = str_or_null($row['external_id'] ?? null, 500);
            $emp = str_or_null($row['employee_no'] ?? null, 40);
            $p = self::find($idx, $ext, $username, $email, $emp);
            $status = isset($row['status']) && $row['status'] !== '' ? Teyit::personStatus($row['status']) : 'active';
            $leftOn = Teyit::parseDate($row['left_on'] ?? null);
            $vals = [
                'username' => $username, 'email' => $email, 'employee_no' => $emp,
                'name' => mb_substr(trim((string) $row['name']), 0, 160),
                'title' => str_or_null($row['title'] ?? null, 160),
                'department' => str_or_null($row['department'] ?? null, 120),
                'status' => $status,
                'left_on' => $status === 'active' ? null : ($leftOn ? substr($leftOn, 0, 10) : ($p['left_on'] ?? date('Y-m-d'))),
                'external_id' => $ext,
            ];
            if ($p === null) {
                $id = Db::insert('INSERT INTO people (username, email, employee_no, name, title, department, status, left_on, source, external_id, last_seen_at)
                                  VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())',
                    [$vals['username'], $vals['email'], $vals['employee_no'], $vals['name'], $vals['title'], $vals['department'], $vals['status'], $vals['left_on'], $source, $vals['external_id']]);
                $added++;
                $p = ['id' => $id] + $vals + ['source' => $source, 'manager_id' => null];
                foreach (['external_id', 'username', 'email', 'employee_no'] as $k) {
                    if ($vals[$k] !== null) {
                        $idx[$k][Teyit::norm($vals[$k])] = $p;
                    }
                }
            } else {
                // Boş gelen alan mevcut değeri silmez (CSV'de sütun olmayabilir).
                $upd = [];
                foreach ($vals as $k => $v) {
                    if ($v === null && !in_array($k, ['left_on'], true)) {
                        continue;
                    }
                    if ((string) ($p[$k] ?? '') !== (string) ($v ?? '')) {
                        $upd[$k] = $v;
                    }
                }
                if (isset($upd['status'])) {
                    $statusChanges[] = ['name' => $vals['name'], 'from' => $p['status'], 'to' => $upd['status']];
                }
                if ($upd) {
                    $set = implode(', ', array_map(static fn ($k) => "$k = ?", array_keys($upd)));
                    Db::exec("UPDATE people SET $set, source = ?, last_seen_at = NOW() WHERE id = ?", [...array_values($upd), $source, $p['id']]);
                    $changed++;
                } else {
                    Db::exec('UPDATE people SET last_seen_at = NOW() WHERE id = ?', [$p['id']]);
                }
            }
            $seen[(int) $p['id']] = true;
            if (array_key_exists('manager', $row)) {
                $managerRefs[(int) $p['id']] = trim((string) $row['manager']);
            }
        }

        // Yöneticiler: tüm kişiler eklendikten sonra çözülür.
        $idx = self::index(Db::all('SELECT * FROM people'));
        $noManager = 0;
        foreach ($managerRefs as $pid => $ref) {
            $m = $ref === '' ? null : self::find($idx, $ref, $ref, Teyit::norm($ref), $ref);
            if ($ref !== '' && $m === null) {
                $noManager++;
            }
            $mid = $m !== null && (int) $m['id'] !== $pid ? (int) $m['id'] : null;
            Db::exec('UPDATE people SET manager_id = ? WHERE id = ? AND NOT (manager_id <=> ?)', [$mid, $pid, $mid]);
        }

        $gone = 0;
        if ($full) {
            $newStatus = $source === 'ldap' ? 'disabled' : 'leaver';
            foreach (Db::all("SELECT id, name, status FROM people WHERE source = ? AND status = 'active'", [$source]) as $p) {
                if (!isset($seen[(int) $p['id']])) {
                    Db::exec('UPDATE people SET status = ?, left_on = COALESCE(left_on, CURDATE()) WHERE id = ?', [$newStatus, $p['id']]);
                    $statusChanges[] = ['name' => $p['name'], 'from' => 'active', 'to' => $newStatus];
                    $gone++;
                }
            }
        }

        // Kişisi değişen hesapları yeniden eşleştir (yeni eklenen kişiler sahipsiz hesapları sahiplenir).
        $relinked = Access::relinkPeople();

        Db::exec('UPDATE imports SET added = ?, changed = ?, removed = ?, unmatched = ? WHERE id = ?', [$added, $changed, $gone, $noManager, $importId]);
        Audit::log('people.import', 'import', $code, ['source' => $source, 'file' => $fileName, 'rows' => count($rows), 'added' => $added, 'changed' => $changed, 'gone' => $gone]);
        return [
            'code' => $code, 'rows' => count($rows), 'added' => $added, 'changed' => $changed, 'gone' => $gone,
            'manager_missing' => $noManager, 'status_changes' => $statusChanges, 'relinked' => $relinked,
            'leavers_with_access' => (int) Db::value(
                "SELECT COUNT(DISTINCT p.id) FROM people p JOIN accounts a ON a.person_id = p.id AND a.removed_at IS NULL AND a.account_status = 'active'
                  WHERE p.status <> 'active'"),
        ];
    }

    /** Eşleştirme dizini: external_id, username, email, employee_no → kişi. */
    public static function index(array $people): array
    {
        $idx = ['external_id' => [], 'username' => [], 'email' => [], 'employee_no' => []];
        foreach ($people as $p) {
            foreach (array_keys($idx) as $k) {
                if (($p[$k] ?? null) !== null && $p[$k] !== '') {
                    $idx[$k][Teyit::norm($p[$k])] = $p;
                }
            }
        }
        return $idx;
    }

    public static function find(array $idx, ?string $ext, ?string $username, ?string $email, ?string $emp): ?array
    {
        foreach ([['external_id', $ext], ['username', $username], ['email', $email], ['employee_no', $emp]] as [$k, $v]) {
            if ($v !== null && $v !== '' && isset($idx[$k][Teyit::norm($v)])) {
                return $idx[$k][Teyit::norm($v)];
            }
        }
        // "KURUM\ayse.kaya" ya da "ayse.kaya@kurum.local" → kullanıcı adı.
        foreach ([$username, $email] as $v) {
            if ($v === null || $v === '') {
                continue;
            }
            $short = Teyit::norm(preg_replace('/^.*\\\\/', '', preg_replace('/@.*$/', '', $v)));
            if ($short !== '' && isset($idx['username'][$short])) {
                return $idx['username'][$short];
            }
        }
        return null;
    }

    public static function get(int $id): ?array
    {
        return Db::one('SELECT p.*, m.name AS manager_name, m.email AS manager_email FROM people p LEFT JOIN people m ON m.id = p.manager_id WHERE p.id = ?', [$id]);
    }

    /** Liste: süzgeçler q, status, department, flag (leaver_access | no_manager | orphanless). */
    public static function list(array $f = []): array
    {
        $where = ['1=1'];
        $args = [];
        if (($f['q'] ?? '') !== '') {
            $where[] = '(p.name LIKE ? OR p.username LIKE ? OR p.email LIKE ? OR p.employee_no LIKE ?)';
            $q = '%' . $f['q'] . '%';
            array_push($args, $q, $q, $q, $q);
        }
        if (isset(Teyit::PERSON_STATUSES[$f['status'] ?? ''])) {
            $where[] = 'p.status = ?';
            $args[] = $f['status'];
        }
        if (($f['department'] ?? '') !== '') {
            $where[] = 'p.department = ?';
            $args[] = $f['department'];
        }
        if (($f['flag'] ?? '') === 'leaver_access') {
            $where[] = "p.status <> 'active' AND EXISTS (SELECT 1 FROM accounts a WHERE a.person_id = p.id AND a.removed_at IS NULL AND a.account_status = 'active')";
        } elseif (($f['flag'] ?? '') === 'no_manager') {
            $where[] = "p.status = 'active' AND p.manager_id IS NULL";
        }
        return Db::all(
            'SELECT p.*, m.name AS manager_name,
                    (SELECT COUNT(*) FROM accounts a WHERE a.person_id = p.id AND a.removed_at IS NULL) AS access_n,
                    (SELECT COUNT(*) FROM accounts a JOIN entitlements e ON e.id = a.entitlement_id
                      WHERE a.person_id = p.id AND a.removed_at IS NULL AND e.is_privileged = 1) AS priv_n
               FROM people p LEFT JOIN people m ON m.id = p.manager_id
              WHERE ' . implode(' AND ', $where) . ' ORDER BY p.status = \'active\' DESC, p.name LIMIT 2000', $args);
    }

    public static function departments(): array
    {
        return array_column(Db::all("SELECT DISTINCT department FROM people WHERE department IS NOT NULL AND department <> '' ORDER BY department"), 'department');
    }
}

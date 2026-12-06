<?php
declare(strict_types=1);

namespace Teyit;

/**
 * Gözden geçirme kampanyaları.
 *
 * Kampanya açılırken kapsamdaki sistemlerin o anki erişimleri review_items
 * tablosuna kopyalanır, her kaleme risk işaretleri ve bir gözden geçiren verilir.
 * Sonraki içe aktarmalar bu kopyayı değiştirmez; kanıt, kampanya anının kaydıdır.
 */
final class Campaigns
{
    /** Gerekçesiz "kalsın" denemeyen işaretler. */
    public const RISK_FLAGS = ['leaver', 'orphan', 'sod', 'privileged', 'dormant', 'disabled_account'];

    public static function get(int $id): ?array
    {
        $c = Db::one('SELECT c.*, u.name AS created_by_name, o.name AS opened_by_name, x.name AS closed_by_name
                        FROM campaigns c LEFT JOIN users u ON u.id = c.created_by LEFT JOIN users o ON o.id = c.opened_by
                        LEFT JOIN users x ON x.id = c.closed_by WHERE c.id = ?', [$id]);
        if ($c !== null) {
            $c['apps'] = Db::all('SELECT a.id, a.name FROM campaign_apps ca JOIN apps a ON a.id = ca.app_id WHERE ca.campaign_id = ? ORDER BY a.name', [$id]);
        }
        return $c;
    }

    public static function byCode(string $code): ?array
    {
        $id = Db::value('SELECT id FROM campaigns WHERE code = ?', [$code]);
        return $id ? self::get((int) $id) : null;
    }

    public static function list(): array
    {
        return Db::all(
            "SELECT c.*,
                    (SELECT COUNT(*) FROM review_items i WHERE i.campaign_id = c.id) AS item_n,
                    (SELECT COUNT(*) FROM review_items i WHERE i.campaign_id = c.id AND i.decision <> 'pending') AS done_n,
                    (SELECT COUNT(*) FROM review_items i WHERE i.campaign_id = c.id AND i.decision = 'revoke') AS revoke_n,
                    (SELECT GROUP_CONCAT(a.name ORDER BY a.name SEPARATOR ', ') FROM campaign_apps ca JOIN apps a ON a.id = ca.app_id WHERE ca.campaign_id = c.id) AS app_names
               FROM campaigns c ORDER BY FIELD(c.status, 'active', 'draft', 'closed'), c.id DESC");
    }

    /** Taslak kampanya oluşturur ya da günceller. */
    public static function save(?int $id, array $v, array $appIds): int
    {
        $name = str_or_null($v['name'] ?? null, 160) ?? throw new \DomainException('Kampanyaya bir ad verin (ör. "2026 4. çeyrek erişim gözden geçirmesi").');
        $due = date_or_null($v['due_on'] ?? null, 'Son gün') ?? throw new \DomainException('Son günü seçin.');
        if ($due < date('Y-m-d')) {
            throw new \DomainException('Son gün bugünden önce olamaz.');
        }
        $mode = isset(Teyit::REVIEWER_MODES[$v['reviewer_mode'] ?? '']) ? $v['reviewer_mode'] : 'manager';
        $scope = isset(Teyit::SCOPES[$v['scope'] ?? '']) ? $v['scope'] : 'all';
        $appIds = array_values(array_unique(array_map('intval', $appIds)));
        if ($appIds === []) {
            throw new \DomainException('En az bir sistem seçin.');
        }
        $known = array_map('intval', array_column(Db::all('SELECT id FROM apps WHERE is_active = 1 AND id IN (' . implode(',', $appIds) . ')'), 'id'));
        if (count($known) !== count($appIds)) {
            throw new \DomainException('Seçilen sistemlerden biri bulunamadı ya da pasif.');
        }
        $note = str_or_null($v['note'] ?? null, 1000);
        return Db::tx(static function () use ($id, $name, $due, $mode, $scope, $appIds, $note) {
            if ($id === null) {
                $code = Seq::next('KMP');
                $id = Db::insert('INSERT INTO campaigns (code, name, reviewer_mode, scope, due_on, note, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)',
                    [$code, $name, $mode, $scope, $due, $note, Auth::id()]);
                Audit::log('campaign.create', 'campaign', $code, ['name' => $name, 'apps' => $appIds, 'mode' => $mode, 'scope' => $scope, 'due' => $due]);
            } else {
                $c = self::get($id) ?? throw new \DomainException('Kampanya bulunamadı.');
                if ($c['status'] !== 'draft') {
                    throw new \DomainException('Yalnızca taslak kampanya düzenlenebilir.');
                }
                Db::exec('UPDATE campaigns SET name = ?, reviewer_mode = ?, scope = ?, due_on = ?, note = ? WHERE id = ?', [$name, $mode, $scope, $due, $note, $id]);
                Db::exec('DELETE FROM campaign_apps WHERE campaign_id = ?', [$id]);
                Audit::log('campaign.update', 'campaign', $c['code'], ['name' => $name, 'apps' => $appIds]);
            }
            foreach ($appIds as $a) {
                Db::exec('INSERT INTO campaign_apps (campaign_id, app_id) VALUES (?, ?)', [$id, $a]);
            }
            return $id;
        });
    }

    /** Açık kampanyanın son gününü uzatır. */
    public static function extend(int $id, string $due): void
    {
        $c = self::get($id) ?? throw new \DomainException('Kampanya bulunamadı.');
        if ($c['status'] !== 'active') {
            throw new \DomainException('Yalnızca açık kampanyanın süresi uzatılabilir.');
        }
        $due = date_or_null($due, 'Son gün') ?? throw new \DomainException('Yeni son günü seçin.');
        if ($due <= $c['due_on']) {
            throw new \DomainException('Yeni son gün mevcut son günden sonra olmalı.');
        }
        Db::exec('UPDATE campaigns SET due_on = ? WHERE id = ?', [$due, $id]);
        Audit::log('campaign.extend', 'campaign', $c['code'], ['from' => $c['due_on'], 'to' => $due]);
    }

    public static function deleteDraft(int $id): void
    {
        $c = self::get($id) ?? throw new \DomainException('Kampanya bulunamadı.');
        Db::exec('DELETE FROM campaigns WHERE id = ?', [$id]);
        Audit::log('campaign.delete', 'campaign', $c['code'], ['name' => $c['name']]);
    }

    // ---------------------------------------------------------------- Plan ve açılış

    /**
     * Kampanya açılınca oluşacak kalemleri hesaplar (hiçbir şey yazmaz).
     * Dönüş: ['items' => [...], 'reviewers' => [...], 'missing' => [kişi...], 'unassigned' => n, 'flags' => [işaret => n]]
     */
    public static function plan(int $id): array
    {
        $c = self::get($id) ?? throw new \DomainException('Kampanya bulunamadı.');
        $appIds = array_map('intval', array_column($c['apps'], 'id'));
        if ($appIds === []) {
            return ['items' => [], 'reviewers' => [], 'missing' => [], 'unassigned' => 0, 'flags' => []];
        }
        $in = implode(',', $appIds);
        $rows = Db::all(
            "SELECT c.id AS account_id, c.app_id, c.account_name, c.person_id, c.account_status, c.last_login_at,
                    e.id AS entitlement_id, e.name AS entitlement_name, e.is_privileged,
                    a.name AS app_name, a.owner_user_id, a.dormant_days,
                    p.name AS person_name, p.email AS person_email, p.status AS person_status, p.department, p.manager_id
               FROM accounts c JOIN entitlements e ON e.id = c.entitlement_id JOIN apps a ON a.id = c.app_id
               LEFT JOIN people p ON p.id = c.person_id
              WHERE c.removed_at IS NULL AND c.app_id IN ($in)" . ($c['scope'] === 'privileged' ? ' AND e.is_privileged = 1' : '') . '
              ORDER BY a.name, p.name, c.account_name, e.name');

        $people = [];
        foreach (Db::all('SELECT id, name, email, manager_id, status FROM people') as $p) {
            $people[(int) $p['id']] = $p;
        }
        $users = [];
        $usersById = [];
        foreach (Db::all('SELECT id, name, email, role FROM users WHERE is_active = 1') as $u) {
            $users[Teyit::norm($u['email'])] = $u;
            $usersById[(int) $u['id']] = $u;
        }
        $sod = Sod::conflictsByPerson();
        $prev = self::previousAccounts($id, $appIds);

        $items = [];
        $reviewers = [];
        $missing = [];
        $flagCount = [];
        $unassigned = 0;
        foreach ($rows as $r) {
            $flags = [];
            $notes = [];
            $pid = $r['person_id'] === null ? null : (int) $r['person_id'];
            if ($pid === null) {
                $flags[] = 'orphan';
            } elseif ($r['person_status'] !== 'active' && $r['account_status'] === 'active') {
                $flags[] = 'leaver';
            }
            if ($r['account_status'] === 'disabled') {
                $flags[] = 'disabled_account';
            }
            if ((int) $r['is_privileged'] === 1) {
                $flags[] = 'privileged';
            }
            if (Access::isDormant($r['last_login_at'], $r['dormant_days'] === null ? null : (int) $r['dormant_days'])) {
                $flags[] = 'dormant';
            }
            if ($pid !== null && isset($sod[$pid][(int) $r['entitlement_id']])) {
                $flags[] = 'sod';
                $notes[] = $sod[$pid][(int) $r['entitlement_id']];
            }
            $aid = (int) $r['app_id'];
            if (isset($prev[$aid]) && !isset($prev[$aid][(int) $r['account_id']])) {
                $flags[] = 'new';
            }

            // Gözden geçiren.
            [$reviewer, $reason, $missingPerson] = self::pickReviewer($c['reviewer_mode'], $r, $people, $users, $usersById);
            if ($missingPerson !== null) {
                $missing[(int) $missingPerson['id']] = $missingPerson;
            }
            foreach ($flags as $f) {
                $flagCount[$f] = ($flagCount[$f] ?? 0) + 1;
            }
            $key = $reviewer !== null ? 'u' . $reviewer['id'] : ($missingPerson !== null ? 'p' . $missingPerson['id'] : '');
            if ($key === '') {
                $unassigned++;
            } else {
                $reviewers[$key] ??= ['name' => $reviewer['name'] ?? $missingPerson['name'], 'email' => $reviewer['email'] ?? $missingPerson['email'],
                    'has_account' => $reviewer !== null, 'n' => 0, 'risky' => 0];
                $reviewers[$key]['n']++;
                if (array_intersect($flags, self::RISK_FLAGS)) {
                    $reviewers[$key]['risky']++;
                }
            }
            $items[] = $r + ['flags' => $flags, 'flag_note' => $notes ? mb_substr(implode(' · ', array_unique($notes)), 0, 500) : null,
                'reviewer_user_id' => $reviewer['id'] ?? null, 'reviewer_reason' => $reason, 'reviewer_person_id' => $missingPerson['id'] ?? null];
        }
        uasort($reviewers, static fn ($a, $b) => $b['n'] <=> $a['n']);
        return ['items' => $items, 'reviewers' => array_values($reviewers), 'missing' => array_values($missing), 'unassigned' => $unassigned, 'flags' => $flagCount];
    }

    /**
     * Bir kalemin gözden geçireni. Dönüş: [kullanıcı|null, neden|null, hesabı olmayan yönetici kişi|null]
     * Kişi kendi erişimini gözden geçiremez: öyle olursa bir üst yöneticiye gider.
     */
    private static function pickReviewer(string $mode, array $r, array $people, array $users, array $usersById): array
    {
        $personEmail = Teyit::norm($r['person_email'] ?? '');
        $ownerUser = $r['owner_user_id'] !== null ? ($usersById[(int) $r['owner_user_id']] ?? null) : null;
        $notSelf = static fn (?array $u) => $u !== null && ($personEmail === '' || Teyit::norm($u['email']) !== $personEmail);

        if ($mode === 'manager' && $r['manager_id'] !== null) {
            $m = $people[(int) $r['manager_id']] ?? null;
            if ($m !== null && $m['status'] === 'active') {
                $u = $users[Teyit::norm($m['email'] ?? '')] ?? null;
                if ($notSelf($u)) {
                    return [$u, 'manager', null];
                }
                if ($u === null && ($m['email'] ?? '') !== '') {
                    return [null, 'manager', $m]; // açılışta hesap oluşturulabilir
                }
            }
        }
        if ($notSelf($ownerUser)) {
            return [$ownerUser, 'owner', null];
        }
        // Sistem sahibi kendi erişimini gözden geçiremez: sahibin yöneticisine.
        if ($ownerUser !== null) {
            foreach ($people as $p) {
                if (Teyit::norm($p['email'] ?? '') === Teyit::norm($ownerUser['email']) && $p['manager_id'] !== null) {
                    $m = $people[(int) $p['manager_id']] ?? null;
                    $u = $m ? ($users[Teyit::norm($m['email'] ?? '')] ?? null) : null;
                    if ($notSelf($u)) {
                        return [$u, 'escalated', null];
                    }
                    break;
                }
            }
        }
        return [null, null, null];
    }

    /** Bu sistemlerin bir önceki kampanyadaki hesapları: [app_id => [account_id => true]]. */
    private static function previousAccounts(int $campaignId, array $appIds): array
    {
        $out = [];
        foreach ($appIds as $aid) {
            $prevId = Db::value(
                "SELECT c.id FROM campaigns c JOIN campaign_apps ca ON ca.campaign_id = c.id
                  WHERE ca.app_id = ? AND c.id <> ? AND c.status IN ('active','closed') ORDER BY c.opened_at DESC LIMIT 1", [$aid, $campaignId]);
            if ($prevId) {
                $out[$aid] = array_fill_keys(array_map('intval', array_column(
                    Db::all('SELECT account_id FROM review_items WHERE campaign_id = ? AND app_id = ? AND account_id IS NOT NULL', [$prevId, $aid]), 'account_id')), true);
            }
        }
        return $out;
    }

    /**
     * Kampanyayı açar. $createAccounts: hesabı olmayan yöneticilere gözden geçiren
     * hesabı açılır. Dönüş: ['items' => n, 'created' => [kullanıcı...], 'unassigned' => n]
     */
    public static function open(int $id, bool $createAccounts): array
    {
        return Db::tx(static function () use ($id, $createAccounts) {
            $c = Db::one('SELECT * FROM campaigns WHERE id = ? FOR UPDATE', [$id]) ?? throw new \DomainException('Kampanya bulunamadı.');
            if ($c['status'] !== 'draft') {
                throw new \DomainException('Kampanya zaten açılmış.');
            }
            $plan = self::plan($id);
            if ($plan['items'] === []) {
                throw new \DomainException('Kapsamdaki sistemlerde gözden geçirilecek erişim yok. Önce erişim listelerini yükleyin.');
            }
            $created = [];
            $personUser = [];
            if ($createAccounts) {
                foreach ($plan['missing'] as $p) {
                    $u = Users::ensureReviewer($p);
                    $personUser[(int) $p['id']] = $u;
                    $created[] = $u;
                }
            }
            $unassigned = 0;
            foreach ($plan['items'] as $it) {
                $rid = $it['reviewer_user_id'];
                $reason = $it['reviewer_reason'];
                if ($rid === null && $it['reviewer_person_id'] !== null && isset($personUser[(int) $it['reviewer_person_id']])) {
                    $rid = (int) $personUser[(int) $it['reviewer_person_id']]['id'];
                }
                if ($rid === null) {
                    $reason = null;
                    $unassigned++;
                }
                Db::insert(
                    'INSERT INTO review_items (campaign_id, account_id, app_id, person_id, app_name, account_name, entitlement_name, person_name, person_email,
                                               person_status, department, last_login_at, flags, flag_note, reviewer_user_id, reviewer_reason)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$id, $it['account_id'], $it['app_id'], $it['person_id'], $it['app_name'], $it['account_name'], $it['entitlement_name'],
                        $it['person_name'], $it['person_email'] ? Teyit::norm($it['person_email']) : null, $it['person_status'], $it['department'],
                        $it['last_login_at'], implode(',', $it['flags']), $it['flag_note'], $rid, $reason]);
            }
            Db::exec("UPDATE campaigns SET status = 'active', opened_by = ? WHERE id = ?", [Auth::id(), $id]);
            Audit::log('campaign.open', 'campaign', $c['code'], ['items' => count($plan['items']), 'reviewers_created' => count($created), 'unassigned' => $unassigned]);
            return ['items' => count($plan['items']), 'created' => $created, 'unassigned' => $unassigned];
        });
    }

    public static function close(int $id): array
    {
        $c = self::get($id) ?? throw new \DomainException('Kampanya bulunamadı.');
        if ($c['status'] !== 'active') {
            throw new \DomainException('Yalnızca açık kampanya kapatılabilir.');
        }
        $s = self::stats($id);
        Db::exec("UPDATE campaigns SET status = 'closed', closed_by = ? WHERE id = ?", [Auth::id(), $id]);
        Audit::log('campaign.close', 'campaign', $c['code'], ['total' => $s['total'], 'pending' => $s['pending'], 'revoke' => $s['revoke_n']]);
        return $s;
    }

    // ---------------------------------------------------------------- Kararlar

    /**
     * Gözden geçirenin kararı. Yalnızca kendisine atanmış kalemler.
     * Riskli işaretli kaleme gerekçesiz "kalsın" denemez (tetikleyici de denetler).
     * Dönüş: işlenen kalem sayısı.
     */
    public static function decide(array $itemIds, string $decision, ?string $comment, array $user): int
    {
        if (!in_array($decision, ['keep', 'revoke', 'pending'], true)) {
            throw new \DomainException('Geçersiz karar.');
        }
        $itemIds = array_values(array_unique(array_map('intval', $itemIds)));
        if ($itemIds === []) {
            throw new \DomainException('Kalem seçin.');
        }
        $comment = str_or_null($comment, 1000);
        return Db::tx(static function () use ($itemIds, $decision, $comment, $user) {
            $items = Db::all('SELECT i.*, c.status AS campaign_status, c.code FROM review_items i JOIN campaigns c ON c.id = i.campaign_id
                               WHERE i.id IN (' . implode(',', $itemIds) . ') FOR UPDATE');
            if (count($items) !== count($itemIds)) {
                throw new \DomainException('Kalemlerden biri bulunamadı.');
            }
            $risky = 0;
            foreach ($items as $it) {
                if ((int) $it['reviewer_user_id'] !== (int) $user['id']) {
                    throw new \DomainException('Yalnızca size atanmış kalemlere karar verebilirsiniz.');
                }
                if ($it['campaign_status'] !== 'active') {
                    throw new \DomainException("{$it['code']} açık değil; kararlar değiştirilemez.");
                }
                if ($decision === 'keep' && array_intersect(set_list($it['flags']), self::RISK_FLAGS) && mb_strlen((string) $comment) < 5) {
                    $risky++;
                }
            }
            if ($risky) {
                throw new \DomainException("Seçtiklerinizden $risky tanesi riskli işaretli (ayrılan kişi, sahipsiz hesap, ayrıcalıklı yetki…). Bunları korumak için gerekçe yazın.");
            }
            foreach ($items as $it) {
                $newComment = $comment ?? ($decision === $it['decision'] ? $it['comment'] : null);
                Db::exec('UPDATE review_items SET decision = ?, comment = ?, decided_by = ? WHERE id = ?',
                    [$decision, $newComment, $decision === 'pending' ? null : $user['id'], $it['id']]);
            }
            $codes = array_unique(array_column($items, 'code'));
            Audit::log('review.decide', 'campaign', implode(',', $codes), ['items' => $itemIds, 'decision' => $decision, 'comment' => $comment]);
            return count($items);
        });
    }

    /** Kalemleri başka bir gözden geçirene atar (erişim sorumlusu / yönetici). */
    public static function reassign(array $itemIds, int $userId): int
    {
        $itemIds = array_values(array_unique(array_map('intval', $itemIds)));
        if ($itemIds === []) {
            throw new \DomainException('Kalem seçin.');
        }
        $u = Db::one('SELECT id, name FROM users WHERE id = ? AND is_active = 1', [$userId]) ?? throw new \DomainException('Gözden geçiren etkin bir kullanıcı olmalı.');
        return Db::tx(static function () use ($itemIds, $u) {
            $n = 0;
            foreach ($itemIds as $iid) {
                // Karar verilmiş kalem yeniden atanınca karar sıfırlanır: yeni kişi kendisi karar versin.
                $n += Db::exec("UPDATE review_items SET reviewer_user_id = ?, reviewer_reason = 'assigned', decision = 'pending', comment = NULL WHERE id = ?",
                    [$u['id'], $iid]);
            }
            Audit::log('review.reassign', 'review_item', null, ['items' => $itemIds, 'to' => $u['name']]);
            return $n;
        });
    }

    /** Erişimin kaldırıldığını elle bildirir (doğrulama sonraki içe aktarmada). */
    public static function markRemoved(int $itemId, string $note, array $user): void
    {
        $it = Db::one('SELECT i.*, a.owner_user_id FROM review_items i JOIN apps a ON a.id = i.app_id WHERE i.id = ?', [$itemId]) ?? throw new \DomainException('Kalem bulunamadı.');
        if (!in_array($user['role'], ['admin', 'editor'], true) && (int) $it['owner_user_id'] !== (int) $user['id']) {
            throw new \DomainException('Kaldırmayı yalnızca sistem sahibi ya da erişim sorumlusu bildirebilir.');
        }
        if ($it['remediation'] !== 'open') {
            throw new \DomainException('Bu kalem kaldırılmayı beklemiyor.');
        }
        Db::exec("UPDATE review_items SET remediation = 'done_manual', remediation_note = ?, remediated_by = ? WHERE id = ?", [mb_substr(trim($note), 0, 1000), $user['id'], $itemId]);
        Audit::log('review.removed', 'review_item', (string) $itemId, ['account' => $it['account_name'], 'app' => $it['app_name'], 'note' => $note]);
    }

    // ---------------------------------------------------------------- Okuma

    public static function stats(int $id): array
    {
        $s = Db::one(
            "SELECT COUNT(*) AS total,
                    SUM(decision = 'pending') AS pending, SUM(decision = 'keep') AS keep_n, SUM(decision = 'revoke') AS revoke_n,
                    SUM(reviewer_user_id IS NULL) AS unassigned,
                    SUM(remediation = 'open') AS rem_open, SUM(remediation = 'done_manual') AS rem_manual, SUM(remediation = 'verified') AS rem_verified,
                    SUM(flags <> '' AND flags <> 'new') AS risky,
                    SUM(FIND_IN_SET('leaver', flags) > 0) AS f_leaver, SUM(FIND_IN_SET('orphan', flags) > 0) AS f_orphan,
                    SUM(FIND_IN_SET('privileged', flags) > 0) AS f_privileged, SUM(FIND_IN_SET('dormant', flags) > 0) AS f_dormant,
                    SUM(FIND_IN_SET('sod', flags) > 0) AS f_sod, SUM(FIND_IN_SET('new', flags) > 0) AS f_new,
                    SUM(FIND_IN_SET('disabled_account', flags) > 0) AS f_disabled_account
               FROM review_items WHERE campaign_id = ?", [$id]) ?? [];
        $s = array_map('intval', $s);
        $s['pct'] = $s['total'] ? (int) floor(100 * ($s['total'] - $s['pending']) / $s['total']) : 0;
        return $s;
    }

    /** Gözden geçiren başına ilerleme. */
    public static function byReviewer(int $id): array
    {
        return Db::all(
            "SELECT i.reviewer_user_id, u.name, u.email, u.auth_source, u.last_login_at,
                    COUNT(*) AS total, SUM(i.decision <> 'pending') AS done, SUM(i.decision = 'revoke') AS revoke_n,
                    SUM(i.decision = 'pending' AND i.flags <> '' AND i.flags <> 'new') AS risky_pending
               FROM review_items i LEFT JOIN users u ON u.id = i.reviewer_user_id
              WHERE i.campaign_id = ? GROUP BY i.reviewer_user_id, u.name, u.email, u.auth_source, u.last_login_at
              ORDER BY i.reviewer_user_id IS NULL DESC, (COUNT(*) - SUM(i.decision <> 'pending')) DESC, u.name", [$id]);
    }

    /** Kalem listesi. Süzgeçler: reviewer (id | 'none'), decision, flag, app, q, remediation. */
    public static function items(int $id, array $f = []): array
    {
        $where = ['i.campaign_id = ?'];
        $args = [$id];
        if (($f['reviewer'] ?? '') === 'none') {
            $where[] = 'i.reviewer_user_id IS NULL';
        } elseif (id_or_null($f['reviewer'] ?? null)) {
            $where[] = 'i.reviewer_user_id = ?';
            $args[] = (int) $f['reviewer'];
        }
        if (isset(Teyit::DECISIONS[$f['decision'] ?? ''])) {
            $where[] = 'i.decision = ?';
            $args[] = $f['decision'];
        }
        if (isset(Teyit::FLAGS[$f['flag'] ?? ''])) {
            $where[] = 'FIND_IN_SET(?, i.flags) > 0';
            $args[] = $f['flag'];
        } elseif (($f['flag'] ?? '') === 'risky') {
            $where[] = "i.flags <> '' AND i.flags <> 'new'";
        }
        if (id_or_null($f['app'] ?? null)) {
            $where[] = 'i.app_id = ?';
            $args[] = (int) $f['app'];
        }
        if (isset(Teyit::REMEDIATION[$f['remediation'] ?? ''])) {
            $where[] = 'i.remediation = ?';
            $args[] = $f['remediation'];
        }
        if (($f['q'] ?? '') !== '') {
            $where[] = '(i.person_name LIKE ? OR i.account_name LIKE ? OR i.entitlement_name LIKE ? OR i.department LIKE ?)';
            $q = '%' . $f['q'] . '%';
            array_push($args, $q, $q, $q, $q);
        }
        return Db::all(
            'SELECT i.*, u.name AS reviewer_name, d.name AS decided_by_name, r.name AS remediated_by_name
               FROM review_items i LEFT JOIN users u ON u.id = i.reviewer_user_id LEFT JOIN users d ON d.id = i.decided_by
               LEFT JOIN users r ON r.id = i.remediated_by
              WHERE ' . implode(' AND ', $where) . "
              ORDER BY i.decision = 'pending' DESC, (i.flags <> '' AND i.flags <> 'new') DESC, i.person_name IS NULL DESC, i.person_name, i.app_name, i.account_name, i.entitlement_name
              LIMIT 5000", $args);
    }

    /** Bir gözden geçirenin açık kampanyalardaki kalemleri, kişiye göre gruplu. */
    public static function myQueue(int $userId, string $show = 'pending'): array
    {
        $rows = Db::all(
            "SELECT i.*, c.code, c.name AS campaign_name, c.due_on
               FROM review_items i JOIN campaigns c ON c.id = i.campaign_id
              WHERE i.reviewer_user_id = ? AND c.status = 'active'" . ($show === 'pending' ? " AND i.decision = 'pending'" : '') . "
              ORDER BY c.due_on, i.person_name IS NULL DESC, i.person_name, i.account_name, i.app_name, i.entitlement_name", [$userId]);
        $groups = [];
        foreach ($rows as $r) {
            $k = $r['person_id'] !== null ? 'p' . $r['person_id'] : 'a' . $r['app_id'] . ':' . $r['account_name'];
            $groups[$k] ??= ['person_name' => $r['person_name'], 'department' => $r['department'], 'person_status' => $r['person_status'],
                'account_name' => $r['account_name'], 'items' => []];
            $groups[$k]['items'][] = $r;
        }
        return $groups;
    }

    /** Kaldırılmayı bekleyen ya da elle bildirilmiş kalemler (tüm kampanyalar). */
    public static function remediation(array $f = [], ?int $ownerId = null): array
    {
        $where = ["i.remediation IN ('open','done_manual')"];
        $args = [];
        if ($ownerId !== null) {
            $where[] = 'a.owner_user_id = ?';
            $args[] = $ownerId;
        }
        if (id_or_null($f['app'] ?? null)) {
            $where[] = 'i.app_id = ?';
            $args[] = (int) $f['app'];
        }
        if (($f['state'] ?? '') === 'open' || ($f['state'] ?? '') === 'done_manual') {
            $where[] = 'i.remediation = ?';
            $args[] = $f['state'];
        }
        return Db::all(
            'SELECT i.*, c.code, c.name AS campaign_name, a.owner_user_id, o.name AS owner_name, d.name AS decided_by_name, r.name AS remediated_by_name,
                    DATEDIFF(CURDATE(), DATE(i.decided_at)) AS age
               FROM review_items i JOIN campaigns c ON c.id = i.campaign_id JOIN apps a ON a.id = i.app_id
               LEFT JOIN users o ON o.id = a.owner_user_id LEFT JOIN users d ON d.id = i.decided_by LEFT JOIN users r ON r.id = i.remediated_by
              WHERE ' . implode(' AND ', $where) . ' ORDER BY i.remediation, i.decided_at LIMIT 2000', $args);
    }
}

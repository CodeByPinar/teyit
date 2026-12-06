<?php
declare(strict_types=1);

namespace Teyit;

/** Panel sayıları. */
final class Stats
{
    public static function summary(): array
    {
        $dormant = Teyit::dormantDays(null);
        $stale = max(1, (int) setting('stale_import_days', '90'));
        $s = Db::one(
            "SELECT (SELECT COUNT(*) FROM people WHERE status = 'active') AS people_active,
                    (SELECT COUNT(*) FROM people WHERE status = 'active' AND manager_id IS NULL) AS no_manager,
                    (SELECT COUNT(DISTINCT p.id) FROM people p JOIN accounts a ON a.person_id = p.id AND a.removed_at IS NULL AND a.account_status = 'active'
                      WHERE p.status <> 'active') AS leavers,
                    (SELECT COUNT(*) FROM accounts a JOIN people p ON p.id = a.person_id
                      WHERE a.removed_at IS NULL AND a.account_status = 'active' AND p.status <> 'active') AS leaver_access,
                    (SELECT COUNT(*) FROM (SELECT DISTINCT app_id, account_name FROM accounts WHERE removed_at IS NULL AND person_id IS NULL) x) AS orphans,
                    (SELECT COUNT(*) FROM (SELECT DISTINCT app_id, account_name FROM accounts WHERE removed_at IS NULL) x) AS accounts,
                    (SELECT COUNT(*) FROM accounts WHERE removed_at IS NULL) AS access_n,
                    (SELECT COUNT(*) FROM accounts a JOIN entitlements e ON e.id = a.entitlement_id WHERE a.removed_at IS NULL AND e.is_privileged = 1) AS privileged,
                    (SELECT COUNT(*) FROM accounts a JOIN apps ap ON ap.id = a.app_id
                      WHERE a.removed_at IS NULL AND a.last_login_at IS NOT NULL AND a.last_login_at < NOW() - INTERVAL COALESCE(ap.dormant_days, ?) DAY) AS dormant,
                    (SELECT COUNT(*) FROM apps WHERE is_active = 1) AS apps,
                    (SELECT COUNT(*) FROM apps WHERE is_active = 1 AND (last_import_at IS NULL OR last_import_at < NOW() - INTERVAL ? DAY)) AS stale_apps,
                    (SELECT COUNT(*) FROM review_items WHERE remediation = 'open') AS rem_open,
                    (SELECT COUNT(*) FROM review_items WHERE remediation = 'done_manual') AS rem_manual,
                    (SELECT MAX(DATEDIFF(CURDATE(), DATE(decided_at))) FROM review_items WHERE remediation IN ('open','done_manual')) AS rem_oldest",
            [$dormant, $stale]) ?? [];
        $s = array_map(static fn ($v) => $v === null ? null : (int) $v, $s);
        $s['sod'] = count(array_unique(array_column(Sod::conflicts(), 'person_id')));
        return $s;
    }

    /** Açık kampanyalar ve ilerlemeleri. */
    public static function activeCampaigns(): array
    {
        $out = [];
        foreach (Db::all("SELECT id FROM campaigns WHERE status = 'active' ORDER BY due_on") as $r) {
            $c = Campaigns::get((int) $r['id']);
            $c['stats'] = Campaigns::stats((int) $r['id']);
            $c['late_reviewers'] = (int) Db::value(
                "SELECT COUNT(DISTINCT reviewer_user_id) FROM review_items WHERE campaign_id = ? AND decision = 'pending' AND reviewer_user_id IS NOT NULL", [$r['id']]);
            $out[] = $c;
        }
        return $out;
    }

    /** Son kapanan kampanya (özet kartı için). */
    public static function lastClosed(): ?array
    {
        $id = Db::value("SELECT id FROM campaigns WHERE status = 'closed' ORDER BY closed_at DESC LIMIT 1");
        if (!$id) {
            return null;
        }
        $c = Campaigns::get((int) $id);
        $c['stats'] = Campaigns::stats((int) $id);
        return $c;
    }

    /** Ayrılan ama erişimi duran kişiler (en çok erişimi olan önce). */
    public static function leavers(int $limit = 8): array
    {
        return Db::all(
            "SELECT p.id, p.name, p.department, p.status, p.left_on, COUNT(*) AS access_n,
                    GROUP_CONCAT(DISTINCT ap.name ORDER BY ap.name SEPARATOR ', ') AS apps
               FROM people p JOIN accounts a ON a.person_id = p.id AND a.removed_at IS NULL AND a.account_status = 'active'
               JOIN apps ap ON ap.id = a.app_id
              WHERE p.status <> 'active' GROUP BY p.id, p.name, p.department, p.status, p.left_on
              ORDER BY p.left_on IS NULL, p.left_on, access_n DESC LIMIT $limit");
    }

    /** Uygulama başına güncellik. */
    public static function appFreshness(): array
    {
        return Db::all(
            "SELECT a.id, a.name, a.source, a.last_import_at, DATEDIFF(CURDATE(), DATE(a.last_import_at)) AS age,
                    (SELECT COUNT(DISTINCT c.account_name) FROM accounts c WHERE c.app_id = a.id AND c.removed_at IS NULL) AS account_n,
                    (SELECT COUNT(DISTINCT c.account_name) FROM accounts c WHERE c.app_id = a.id AND c.removed_at IS NULL AND c.person_id IS NULL) AS orphan_n
               FROM apps a WHERE a.is_active = 1 ORDER BY a.last_import_at IS NULL DESC, a.last_import_at, a.name");
    }
}

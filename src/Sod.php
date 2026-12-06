<?php
declare(strict_types=1);

namespace Teyit;

/** Görev ayrılığı kuralları: aynı kişide birlikte bulunmaması gereken iki yetki. */
final class Sod
{
    public static function rules(): array
    {
        return Db::all(
            "SELECT r.*, ea.name AS ent_a, eb.name AS ent_b, aa.name AS app_a, ab.name AS app_b,
                    (SELECT COUNT(DISTINCT ca.person_id) FROM accounts ca JOIN accounts cb ON cb.person_id = ca.person_id
                      WHERE ca.entitlement_id = r.ent_a_id AND cb.entitlement_id = r.ent_b_id
                        AND ca.removed_at IS NULL AND cb.removed_at IS NULL AND ca.person_id IS NOT NULL) AS conflict_n
               FROM sod_rules r JOIN entitlements ea ON ea.id = r.ent_a_id JOIN entitlements eb ON eb.id = r.ent_b_id
               JOIN apps aa ON aa.id = ea.app_id JOIN apps ab ON ab.id = eb.app_id
              ORDER BY r.is_active DESC, r.name");
    }

    public static function create(string $name, int $a, int $b, ?string $desc): int
    {
        $name = str_or_null($name, 160) ?? throw new \DomainException('Kurala bir ad verin (ör. "Satın alma talebi ve onayı").');
        if ($a === $b || $a <= 0 || $b <= 0) {
            throw new \DomainException('İki farklı yetki seçin.');
        }
        [$a, $b] = [min($a, $b), max($a, $b)];
        if ((int) Db::value('SELECT COUNT(*) FROM entitlements WHERE id IN (?, ?)', [$a, $b]) !== 2) {
            throw new \DomainException('Yetki bulunamadı.');
        }
        if (Db::value('SELECT 1 FROM sod_rules WHERE ent_a_id = ? AND ent_b_id = ?', [$a, $b])) {
            throw new \DomainException('Bu iki yetki için zaten bir kural var.');
        }
        $id = Db::insert('INSERT INTO sod_rules (name, ent_a_id, ent_b_id, description, created_by) VALUES (?, ?, ?, ?, ?)',
            [$name, $a, $b, str_or_null($desc, 500), Auth::id()]);
        Audit::log('sod.create', 'sod_rule', (string) $id, ['name' => $name, 'a' => $a, 'b' => $b]);
        return $id;
    }

    public static function toggle(int $id): void
    {
        $r = Db::one('SELECT * FROM sod_rules WHERE id = ?', [$id]) ?? throw new \DomainException('Kural bulunamadı.');
        Db::exec('UPDATE sod_rules SET is_active = 1 - is_active WHERE id = ?', [$id]);
        Audit::log('sod.toggle', 'sod_rule', (string) $id, ['name' => $r['name'], 'active' => !(int) $r['is_active']]);
    }

    /**
     * Güncel çakışmalar: [kişi_id => [yetki_id => "kural adı: diğer yetki"]].
     * Kampanya açılırken kalemleri işaretlemek için kullanılır.
     */
    public static function conflictsByPerson(): array
    {
        $out = [];
        foreach (self::conflicts() as $c) {
            $pid = (int) $c['person_id'];
            $out[$pid][(int) $c['ent_a_id']] = "{$c['rule']}: {$c['app_b']} / {$c['ent_b']} ile birlikte";
            $out[$pid][(int) $c['ent_b_id']] = "{$c['rule']}: {$c['app_a']} / {$c['ent_a']} ile birlikte";
        }
        return $out;
    }

    /** Etkin kurallara takılan kişiler. */
    public static function conflicts(): array
    {
        return Db::all(
            "SELECT DISTINCT r.id AS rule_id, r.name AS rule, r.ent_a_id, r.ent_b_id, p.id AS person_id, p.name AS person_name, p.department,
                    ea.name AS ent_a, eb.name AS ent_b, aa.name AS app_a, ab.name AS app_b
               FROM sod_rules r
               JOIN accounts ca ON ca.entitlement_id = r.ent_a_id AND ca.removed_at IS NULL
               JOIN accounts cb ON cb.entitlement_id = r.ent_b_id AND cb.removed_at IS NULL AND cb.person_id = ca.person_id
               JOIN people p ON p.id = ca.person_id
               JOIN entitlements ea ON ea.id = r.ent_a_id JOIN entitlements eb ON eb.id = r.ent_b_id
               JOIN apps aa ON aa.id = ea.app_id JOIN apps ab ON ab.id = eb.app_id
              WHERE r.is_active = 1 ORDER BY r.name, p.name");
    }

    /** Yetki seçimi için: [sistem adı => [yetki id => ad]]. */
    public static function entitlementOptions(): array
    {
        $out = [];
        foreach (Db::all('SELECT e.id, e.name, a.name AS app FROM entitlements e JOIN apps a ON a.id = e.app_id WHERE a.is_active = 1 ORDER BY a.name, e.name') as $e) {
            $out[$e['app']][(int) $e['id']] = $e['name'];
        }
        return $out;
    }
}

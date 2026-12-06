<?php
declare(strict_types=1);

namespace Teyit;

/**
 * Tanıtım verisi: küçük bir şirket, altı sistem, kapanmış bir kampanya ve
 * yarısı karara bağlanmış açık bir kampanya. Tarihler bugüne göre üretilir.
 * Yalnızca boş veritabanında çalıştırılır.
 */
final class Demo
{
    private const DOMAIN = 'ornek.local';

    /** [kullanıcı adı, ad soyad, birim, unvan, yönetici] */
    private const PEOPLE = [
        ['hakan.yildiz', 'Hakan Yıldız', 'Yönetim', 'Genel Müdür', ''],
        ['selin.celik', 'Selin Çelik', 'Bilgi İşlem', 'Bilgi İşlem Müdürü', 'hakan.yildiz'],
        ['burak.aydin', 'Burak Aydın', 'Bilgi İşlem', 'Sistem Yöneticisi', 'selin.celik'],
        ['emre.koc', 'Emre Koç', 'Bilgi İşlem', 'Ağ Uzmanı', 'selin.celik'],
        ['zeynep.arslan', 'Zeynep Arslan', 'Bilgi İşlem', 'Bilgi Güvenliği Uzmanı', 'selin.celik'],
        ['can.ozturk', 'Can Öztürk', 'Bilgi İşlem', 'Yardım Masası Uzmanı', 'selin.celik'],
        ['ayse.demir', 'Ayşe Demir', 'Muhasebe', 'Muhasebe Müdürü', 'hakan.yildiz'],
        ['mehmet.kaya', 'Mehmet Kaya', 'Muhasebe', 'Muhasebe Uzmanı', 'ayse.demir'],
        ['fatma.sahin', 'Fatma Şahin', 'Muhasebe', 'Muhasebe Uzmanı', 'ayse.demir'],
        ['oguz.kurt', 'Oğuz Kurt', 'Muhasebe', 'Ödemeler Sorumlusu', 'ayse.demir'],
        ['elif.polat', 'Elif Polat', 'Muhasebe', 'Muhasebe Uzmanı', 'ayse.demir'],
        ['gulsen.acar', 'Gülşen Acar', 'İnsan Kaynakları', 'İK Müdürü', 'hakan.yildiz'],
        ['deniz.yalcin', 'Deniz Yalçın', 'İnsan Kaynakları', 'İK Uzmanı', 'gulsen.acar'],
        ['seda.ekinci', 'Seda Ekinci', 'İnsan Kaynakları', 'Bordro Uzmanı', 'gulsen.acar'],
        ['kerem.tas', 'Kerem Taş', 'Satın Alma', 'Satın Alma Müdürü', 'hakan.yildiz'],
        ['irem.bulut', 'İrem Bulut', 'Satın Alma', 'Satın Alma Uzmanı', 'kerem.tas'],
        ['tolga.gunes', 'Tolga Güneş', 'Satın Alma', 'Satın Alma Uzmanı', 'kerem.tas'],
        ['cem.aksoy', 'Cem Aksoy', 'Satın Alma', 'Satın Alma Uzmanı', 'kerem.tas'],
        ['nur.kilic', 'Nur Kılıç', 'Satış', 'Satış Müdürü', 'hakan.yildiz'],
        ['ali.erdem', 'Ali Erdem', 'Satış', 'Satış Temsilcisi', 'nur.kilic'],
        ['buse.yavuz', 'Buse Yavuz', 'Satış', 'Satış Temsilcisi', 'nur.kilic'],
        ['murat.cetin', 'Murat Çetin', 'Satış', 'Satış Temsilcisi', 'nur.kilic'],
        ['ebru.dogan', 'Ebru Doğan', 'Satış', 'Satış Temsilcisi', 'nur.kilic'],
        ['serkan.ucar', 'Serkan Uçar', 'Satış', 'Satış Temsilcisi', 'nur.kilic'],
    ];

    /** Sonradan ayrılanlar: kullanıcı adı => kaç gün önce. */
    private const LEAVERS = ['elif.polat' => 52, 'cem.aksoy' => 67, 'serkan.ucar' => 16];

    /** Teyit kullanıcıları: [kullanıcı adı, rol]. Sistem sahipleri "gözden geçiren". */
    private const USERS = [
        ['selin.celik', 'admin'], ['zeynep.arslan', 'editor'], ['ayse.demir', 'reviewer'], ['gulsen.acar', 'reviewer'],
        ['kerem.tas', 'reviewer'], ['burak.aydin', 'reviewer'],
    ];

    public static function run(string $password): array
    {
        if ((int) Db::value('SELECT COUNT(*) FROM people') > 0 || (int) Db::value('SELECT COUNT(*) FROM apps') > 0) {
            throw new \DomainException('Veritabanında kayıt var; tanıtım verisi yalnızca boş kuruluma yüklenir.');
        }
        mt_srand(2026);
        foreach (['org_name' => 'Örnek Holding A.Ş.', 'setup_done' => '1'] as $k => $v) {
            Db::exec('REPLACE INTO settings (k, v) VALUES (?, ?)', [$k, $v]);
        }
        settings_reset();

        // Kullanıcılar.
        $users = [];
        $byName = array_column(self::PEOPLE, 1, 0);
        foreach (self::USERS as [$un, $role]) {
            $users[$un] = self::user($un . '@' . self::DOMAIN, $byName[$un], $role, $password);
        }
        $users['denetim'] = self::user('ic.denetim@' . self::DOMAIN, 'İç Denetim', 'viewer', $password);
        Auth::actAs($users['zeynep.arslan']);

        // 1) Üç ay önceki durum: herkes çalışıyor.
        People::sync(self::peopleRows([]), 'csv', true, 'personel-eylul.csv');

        $apps = [
            'logo'   => Access::saveApp(null, ['name' => 'Muhasebe (Logo Tiger)', 'description' => 'Genel muhasebe, ödemeler, cari hesaplar', 'owner_user_id' => $users['ayse.demir']['id'], 'criticality' => 'high', 'source' => 'csv']),
            'bordro' => Access::saveApp(null, ['name' => 'İK ve Bordro', 'description' => 'Personel kartları ve bordro', 'owner_user_id' => $users['gulsen.acar']['id'], 'criticality' => 'high', 'source' => 'csv']),
            'erp'    => Access::saveApp(null, ['name' => 'ERP Satın Alma', 'description' => 'Talep, sipariş ve tedarikçi kartları', 'owner_user_id' => $users['kerem.tas']['id'], 'criticality' => 'medium', 'source' => 'csv']),
            'vpn'    => Access::saveApp(null, ['name' => 'VPN', 'description' => 'Uzaktan erişim (FortiGate SSL VPN)', 'owner_user_id' => $users['burak.aydin']['id'], 'criticality' => 'medium', 'source' => 'csv', 'dormant_days' => '60']),
            'ad'     => Access::saveApp(null, ['name' => 'Active Directory', 'description' => 'Dizin grupları', 'owner_user_id' => $users['burak.aydin']['id'], 'criticality' => 'high', 'source' => 'ldap']),
            'glpi'   => Access::saveApp(null, ['name' => 'GLPI', 'description' => 'Yardım masası ve envanter', 'owner_user_id' => $users['burak.aydin']['id'], 'criticality' => 'low', 'source' => 'glpi']),
        ];
        $priv = static fn (string $n): bool => (bool) preg_match('/yönetici|admin|super/iu', $n);
        $old = self::accessRows(true);
        foreach (['logo', 'bordro', 'erp'] as $k) {
            Access::sync($apps[$k], $old[$k], 'csv', "$k-eylul.csv", null, false, $priv);
        }

        // 2) Geçen çeyreğin kampanyası.
        $c1 = Campaigns::save(null, ['name' => date('Y') . ' 3. çeyrek erişim gözden geçirmesi', 'due_on' => date('Y-m-d', strtotime('+1 day')),
            'reviewer_mode' => 'manager', 'scope' => 'all', 'note' => 'ISO 27001 A.5.18'], [$apps['logo'], $apps['bordro'], $apps['erp']]);
        Campaigns::open($c1, true);
        self::decideAll($c1, 1.0);
        Campaigns::close($c1);

        // Kaldırmalar: Logo yeniden yüklenince doğrulanır, ERP'de sahibi elle bildirir.
        $erpOpen = Db::all("SELECT id FROM review_items WHERE campaign_id = ? AND app_id = ? AND remediation = 'open'", [$c1, $apps['erp']]);
        foreach ($erpOpen as $r) {
            Campaigns::markRemoved((int) $r['id'], 'Hesap ERP\'de kapatıldı, iş kaydı 4512', $users['kerem.tas']);
        }

        // 3) Bugünkü durum: üç kişi ayrılmış, bir stajyer gelmiş.
        People::sync(self::peopleRows(self::LEAVERS, true), 'csv', true, 'personel-aralik.csv');
        $now = self::accessRows(false);
        foreach ($apps as $k => $id) {
            if ($k === 'erp') {
                continue; // ERP'nin yeni listesi henüz gelmedi: elle bildirilen kaldırma doğrulama bekliyor
            }
            Access::sync($id, $now[$k], $k === 'ad' ? 'ldap' : ($k === 'glpi' ? 'glpi' : 'csv'), $k === 'ad' || $k === 'glpi' ? null : "$k-aralik.csv", null, false, $priv);
        }

        // Görev ayrılığı kuralları.
        $ent = static fn (string $app, string $name): int => (int) Db::value('SELECT id FROM entitlements WHERE app_id = ? AND name = ?', [$apps[$app], $name]);
        Sod::create('Ödeme girişi ve onayı', $ent('logo', 'Ödeme Girişi'), $ent('logo', 'Ödeme Onayı'), 'Ödemeyi giren kişi onaylayamamalı.');
        Sod::create('Satın alma talebi ve onayı', $ent('erp', 'Talep Girişi'), $ent('erp', 'Satın Alma Onayı'), 'Talebi açan kişi kendi talebini onaylayamamalı.');
        Sod::create('Bordro hazırlama ve onay', $ent('bordro', 'Bordro Hazırlama'), $ent('bordro', 'Bordro Onay'), null);

        // 4) Bu çeyreğin kampanyası, yarısı karara bağlanmış.
        $c2 = Campaigns::save(null, ['name' => date('Y') . ' 4. çeyrek erişim gözden geçirmesi', 'due_on' => date('Y-m-d', strtotime('+9 days')),
            'reviewer_mode' => 'manager', 'scope' => 'all', 'note' => 'ISO 27001 A.5.18 ve KVKK teknik tedbirler'], array_values($apps));
        $open = Campaigns::open($c2, true);
        self::decideAll($c2, 0.55);

        Auth::actAs(null);
        return ['users' => count($users) + count($open['created']), 'people' => count(self::PEOPLE) + 1, 'apps' => count($apps),
            'access' => (int) Db::value('SELECT COUNT(*) FROM accounts WHERE removed_at IS NULL'), 'items' => $open['items']];
    }

    private static function user(string $email, string $name, string $role, string $password): array
    {
        $id = Db::insert('INSERT INTO users (email, name, role, password_hash) VALUES (?, ?, ?, ?)', [$email, $name, $role, password_hash($password, PASSWORD_DEFAULT)]);
        return ['id' => $id, 'email' => $email, 'name' => $name, 'role' => $role, 'totp_enabled' => 0];
    }

    private static function peopleRows(array $leavers, bool $withIntern = false): array
    {
        $rows = [];
        foreach (self::PEOPLE as $i => [$un, $name, $dept, $title, $mgr]) {
            $gone = isset($leavers[$un]);
            $rows[] = ['username' => $un, 'email' => $un . '@' . self::DOMAIN, 'name' => $name, 'department' => $dept, 'title' => $title,
                'employee_no' => (string) (1001 + $i), 'manager' => $mgr, 'status' => $gone ? 'Ayrıldı' : 'Çalışıyor',
                'left_on' => $gone ? date('Y-m-d', strtotime('-' . $leavers[$un] . ' days')) : ''];
        }
        if ($withIntern) {
            // Yöneticisi girilmemiş yeni stajyer.
            $rows[] = ['username' => 'ece.tunc', 'email' => 'ece.tunc@' . self::DOMAIN, 'name' => 'Ece Tunç', 'department' => 'Bilgi İşlem',
                'title' => 'Stajyer', 'employee_no' => '1101', 'manager' => '', 'status' => 'Çalışıyor', 'left_on' => ''];
        }
        return $rows;
    }

    /** Sistem başına erişim satırları. $past: üç ay önceki liste (sonradan kaldırılanlar dahil). */
    private static function accessRows(bool $past): array
    {
        $d = static fn (int $daysAgo): string => date('Y-m-d H:i:s', strtotime("-$daysAgo days") - mt_rand(0, 36000));
        $recent = static fn (): string => $d(mt_rand(0, 12));
        $row = static fn (string $acc, string $ent, ?string $last = null, string $status = 'active'): array =>
            ['account' => $acc, 'entitlement' => $ent, 'person' => '', 'last_login' => $last ?? $recent(), 'status' => $status, 'privileged' => false];

        $logo = [
            $row('ayse.demir', 'Ödeme Onayı'), $row('ayse.demir', 'Raporlama'),
            $row('mehmet.kaya', 'Muhasebe Kullanıcı'), $row('mehmet.kaya', 'Ödeme Girişi'),
            $row('fatma.sahin', 'Muhasebe Kullanıcı'),
            $row('oguz.kurt', 'Ödeme Girişi'), $row('oguz.kurt', 'Ödeme Onayı'),
            $row('elif.polat', 'Muhasebe Kullanıcı', $d($past ? 3 : 55)),
            $row('burak.aydin', 'Sistem Yöneticisi', $d(21)),
            $row('hakan.yildiz', 'Raporlama', $d(9)),
            $row('logo_admin', 'Sistem Yöneticisi', $d(140)),
            $row('stajyer2025', 'Muhasebe Kullanıcı', $d(170)),
        ];
        if ($past) {
            $logo[] = $row('fatma.sahin', 'Ödeme Onayı', $d(40));
            $logo[] = $row('eski.muhasebe', 'Muhasebe Kullanıcı', $d(300));
        }
        $bordro = [
            $row('gulsen.acar', 'Bordro Onay'), $row('gulsen.acar', 'Yönetici'),
            $row('deniz.yalcin', 'Personel Kartı Görüntüleme'),
            $row('seda.ekinci', 'Bordro Hazırlama'), $row('seda.ekinci', 'Bordro Onay', $d(18)),
            $row('burak.aydin', 'Yönetici', $d(210)),
        ];
        $erp = [
            $row('kerem.tas', 'Satın Alma Onayı'), $row('kerem.tas', 'Raporlama'),
            $row('irem.bulut', 'Talep Girişi'), $row('irem.bulut', 'Tedarikçi Kartı'),
            $row('tolga.gunes', 'Talep Girişi'), $row('tolga.gunes', 'Satın Alma Onayı'),
            $row('cem.aksoy', 'Talep Girişi', $d($past ? 2 : 70)),
            $row('ayse.demir', 'Raporlama', $d(30)),
            $row('ali.erdem', 'Talep Girişi', $d(45)),
        ];
        $erp[] = $row('test_satinalma', 'Satın Alma Onayı', $d(400)); // kaldırılacak; ERP listesi henüz yeniden yüklenmedi
        $vpnUsers = ['hakan.yildiz', 'selin.celik', 'zeynep.arslan', 'can.ozturk', 'ayse.demir', 'mehmet.kaya', 'oguz.kurt', 'kerem.tas', 'irem.bulut',
            'nur.kilic', 'ali.erdem', 'buse.yavuz', 'ebru.dogan', 'serkan.ucar', 'gulsen.acar'];
        $vpn = array_map(static fn ($u) => $row($u, 'VPN Kullanıcı', $u === 'serkan.ucar' ? $d(4) : null), $vpnUsers);
        $vpn[] = $row('murat.cetin', 'VPN Kullanıcı', $d(190));
        $vpn[] = $row('burak.aydin', 'VPN Yönetici');
        $vpn[] = $row('emre.koc', 'VPN Yönetici');
        $vpn[] = $row('tedarikci.abc', 'VPN Kullanıcı', $d(33));

        $deptGroup = ['Yönetim' => 'GG-Yonetim', 'Bilgi İşlem' => 'GG-BilgiIslem', 'Muhasebe' => 'GG-Muhasebe', 'İnsan Kaynakları' => 'GG-IK',
            'Satın Alma' => 'GG-SatinAlma', 'Satış' => 'GG-Satis'];
        $ad = [];
        foreach (self::PEOPLE as [$un, , $dept]) {
            $gone = isset(self::LEAVERS[$un]);
            $ad[] = $row($un, $deptGroup[$dept], $gone ? $d(self::LEAVERS[$un]) : null, $gone && $un !== 'cem.aksoy' ? 'disabled' : 'active');
        }
        $ad[] = $row('ece.tunc', 'GG-BilgiIslem');
        foreach (['burak.aydin', 'emre.koc', 'selin.celik'] as $u) {
            $ad[] = $row($u, 'Domain Admins');
        }
        $ad[] = $row('yedek.admin', 'Domain Admins', $d(260));
        foreach (['selin.celik', 'burak.aydin', 'emre.koc', 'can.ozturk', 'oguz.kurt'] as $u) {
            $ad[] = $row($u, 'Uzak Masaüstü Kullanıcıları');
        }

        $glpi = [
            $row('burak.aydin', 'Super-Admin (Kök birim)'), $row('can.ozturk', 'Technician (Kök birim)'), $row('emre.koc', 'Technician (Kök birim)'),
            $row('zeynep.arslan', 'Technician (Kök birim)'), $row('glpi', 'Super-Admin (Kök birim)', $d(320)),
            $row('ayse.demir', 'Self-Service (Kök birim)'), $row('mehmet.kaya', 'Self-Service (Kök birim)'), $row('kerem.tas', 'Self-Service (Kök birim)'),
            $row('nur.kilic', 'Self-Service (Kök birim)'), $row('serkan.ucar', 'Self-Service (Kök birim)', $d(30)),
        ];
        return ['logo' => $logo, 'bordro' => $bordro, 'erp' => $erp, 'vpn' => $vpn, 'ad' => $ad, 'glpi' => $glpi];
    }

    /** Her gözden geçiren, kalemlerinin $share kadarına makul kararlar verir. */
    private static function decideAll(int $campaignId, float $share): void
    {
        $byReviewer = [];
        foreach (Db::all('SELECT * FROM review_items WHERE campaign_id = ? AND reviewer_user_id IS NOT NULL ORDER BY id', [$campaignId]) as $it) {
            $byReviewer[(int) $it['reviewer_user_id']][] = $it;
        }
        $i = 0;
        foreach ($byReviewer as $uid => $items) {
            // Açık kampanyada her üç gözden geçirenden biri hiç başlamamış olsun.
            if ($share < 1 && ($i++ % 3) === 2) {
                continue;
            }
            $u = Db::one('SELECT id, name, email, role FROM users WHERE id = ?', [$uid]);
            $n = (int) ceil(count($items) * ($share < 1 ? $share + 0.2 * (($uid % 3) - 1) : 1));
            foreach (array_slice($items, 0, max(0, min(count($items), $n))) as $it) {
                $flags = set_list($it['flags']);
                [$decision, $comment] = match (true) {
                    in_array('leaver', $flags, true), in_array('orphan', $flags, true) && !str_starts_with($it['account_name'], 'tedarikci') => ['revoke', 'Kişi çalışmıyor ya da hesap kimseye ait değil.'],
                    in_array('orphan', $flags, true) => ['keep', 'Tedarikçinin destek hesabı; sözleşme Mart sonuna kadar.'],
                    in_array('dormant', $flags, true) => ['revoke', null],
                    in_array('sod', $flags, true) && $it['entitlement_name'] !== 'Ödeme Onayı' && $it['entitlement_name'] !== 'Satın Alma Onayı' && $it['entitlement_name'] !== 'Bordro Onay' => ['keep', 'İşi gereği; onay yetkisi kaldırılacak.'],
                    in_array('sod', $flags, true) => ['revoke', 'Görev ayrılığı: onay yetkisi müdürde kalsın.'],
                    in_array('disabled_account', $flags, true) => ['revoke', null],
                    in_array('privileged', $flags, true) => ['keep', 'Görevi gereği yönetici yetkisi gerekli.'],
                    $it['entitlement_name'] === 'Ödeme Onayı' && $it['account_name'] === 'fatma.sahin' => ['revoke', 'Onay yetkisi gerekmiyor.'],
                    default => ['keep', null],
                };
                Campaigns::decide([(int) $it['id']], $decision, $comment, $u);
            }
        }
    }
}

<?php
declare(strict_types=1);

namespace Teyit;

/** Ortak etiketler ve küçük yardımcılar. */
final class Teyit
{
    public const PERSON_STATUSES = ['active' => 'Çalışıyor', 'leaver' => 'Ayrıldı', 'disabled' => 'Hesabı kapalı'];
    public const CRITICALITY = ['low' => 'Düşük', 'medium' => 'Orta', 'high' => 'Yüksek'];
    public const SOURCES = ['csv' => 'CSV / Excel', 'ldap' => 'Active Directory / LDAP', 'glpi' => 'GLPI'];
    public const CAMPAIGN_STATUSES = ['draft' => 'Taslak', 'active' => 'Açık', 'closed' => 'Kapalı'];
    public const REVIEWER_MODES = ['manager' => 'Kişinin yöneticisi', 'owner' => 'Sistem sahibi'];
    public const SCOPES = ['all' => 'Tüm erişimler', 'privileged' => 'Yalnızca ayrıcalıklı yetkiler'];
    public const DECISIONS = ['pending' => 'Karar bekliyor', 'keep' => 'Kalsın', 'revoke' => 'Kaldırılsın'];
    public const REMEDIATION = ['none' => '—', 'open' => 'Kaldırılmayı bekliyor', 'done_manual' => 'Kaldırıldı (bildirildi)', 'verified' => 'Kaldırıldı (doğrulandı)'];
    public const REVIEWER_REASONS = ['manager' => 'Yönetici', 'owner' => 'Sistem sahibi', 'escalated' => 'Bir üst yönetici', 'assigned' => 'Elle atandı'];

    /** İşaret → [etiket, açıklama]. Sıra önem sırasıdır. */
    public const FLAGS = [
        'leaver'           => ['Ayrılan kişi', 'Kişi kurumdan ayrılmış ya da dizin hesabı kapalı, ama bu sistemde erişimi duruyor.'],
        'orphan'           => ['Sahipsiz hesap', 'Hesap personel listesindeki hiçbir kişiyle eşleşmedi.'],
        'sod'              => ['Görev ayrılığı', 'Kişide birlikte bulunmaması gereken iki yetki var.'],
        'privileged'       => ['Ayrıcalıklı', 'Yönetici ya da geniş yetki.'],
        'dormant'          => ['Kullanılmıyor', 'Uzun süredir giriş yapılmamış.'],
        'disabled_account' => ['Hesap kapalı', 'Hesap sistemde devre dışı ama yetki kaydı duruyor.'],
        'new'              => ['Yeni', 'Önceki kampanyada yoktu.'],
    ];

    /** Formdan ya da dosyadan gelen durum metnini kişi durumuna çevirir. */
    public static function personStatus(?string $v): string
    {
        $v = mb_strtolower(trim((string) $v));
        return match (true) {
            $v === '' , in_array($v, ['aktif', 'active', 'çalışıyor', 'calisiyor', 'evet', 'yes', '1', 'true', 'enabled'], true) => 'active',
            in_array($v, ['pasif', 'disabled', 'devre dışı', 'devre disi', 'kapalı', 'kapali', 'inactive'], true) => 'disabled',
            default => 'leaver', // ayrıldı, ayrildi, işten çıktı, 0, hayır…
        };
    }

    /** "evet / 1 / true / x" → true. */
    public static function yes(?string $v): bool
    {
        return in_array(mb_strtolower(trim((string) $v)), ['evet', 'e', 'yes', 'y', '1', 'true', 'x', 'var'], true);
    }

    /** Yaygın tarih biçimlerini MariaDB DATETIME'a çevirir; okunamazsa null. */
    public static function parseDate(?string $v): ?string
    {
        $v = trim((string) $v);
        if ($v === '' || $v === '0' || str_starts_with($v, '0000')) {
            return null;
        }
        foreach (['Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d\TH:i:s', 'Y-m-d', 'd.m.Y H:i:s', 'd.m.Y H:i', 'd.m.Y', 'd/m/Y H:i', 'd/m/Y'] as $f) {
            $d = \DateTimeImmutable::createFromFormat('!' . $f, $v);
            if ($d !== false && $d->format($f) === $v) {
                return $d->format('Y-m-d H:i:s');
            }
        }
        // AD lastLogonTimestamp: 1601'den beri 100 ns.
        if (ctype_digit($v) && strlen($v) >= 17) {
            $ts = intdiv((int) $v, 10_000_000) - 11_644_473_600;
            return $ts > 0 ? date('Y-m-d H:i:s', $ts) : null;
        }
        return null;
    }

    /** Bir sistemin "kullanılmıyor" eşiği (gün). */
    public static function dormantDays(?int $appValue): int
    {
        return $appValue ?: max(7, (int) setting('dormant_days', '90'));
    }

    /** E-posta / kullanıcı adı karşılaştırması için. */
    public static function norm(?string $v): string
    {
        return mb_strtolower(trim((string) $v));
    }
}

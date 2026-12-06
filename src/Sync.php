<?php
declare(strict_types=1);

namespace Teyit;

/** Dizin ve GLPI eşitlemesini çalıştırır ve sonucu sync_runs tablosuna yazar. */
final class Sync
{
    /** Dönüş: ['status' => ok|failed, 'summary' => metin] */
    public static function run(string $source): array
    {
        try {
            if ($source === 'ldap') {
                if (!Ldap::syncEnabled()) {
                    throw new \RuntimeException('Dizin eşitlemesi kapalı (ldap.sync_people / ldap.sync_groups).');
                }
                $r = Ldap::sync();
                $parts = [];
                if ($r['people']) {
                    $p = $r['people'];
                    $parts[] = "Kişiler: {$p['rows']} kayıt, {$p['added']} yeni, {$p['changed']} güncellenen, {$p['gone']} kapanan";
                }
                if ($r['access']) {
                    $a = $r['access'];
                    $parts[] = "{$a['app']}: {$a['added']} yeni, {$a['removed']} kaldırılan erişim" . ($a['verified'] ? ", {$a['verified']} kaldırma doğrulandı" : '');
                }
                $summary = 'Dizin eşitlendi. ' . implode('. ', $parts) . '.';
            } elseif ($source === 'glpi') {
                if (!Glpi::enabled()) {
                    throw new \RuntimeException('GLPI bağlantısı kapalı (glpi.enabled).');
                }
                $a = Glpi::sync();
                $summary = "GLPI eşitlendi: {$a['accounts']} hesap, {$a['added']} yeni, {$a['removed']} kaldırılan erişim"
                    . ($a['verified'] ? ", {$a['verified']} kaldırma doğrulandı" : '') . '.';
            } else {
                throw new \RuntimeException('Bilinmeyen kaynak.');
            }
            $status = 'ok';
        } catch (\DomainException | \RuntimeException $e) {
            $status = 'failed';
            $summary = ($source === 'ldap' ? 'Dizin' : 'GLPI') . ' eşitlenemedi: ' . $e->getMessage();
        }
        Db::insert('INSERT INTO sync_runs (source, status, summary, started_by) VALUES (?, ?, ?, ?)', [$source, $status, mb_substr($summary, 0, 1000), Auth::id()]);
        Audit::log('sync.' . $source, 'sync', null, ['status' => $status, 'summary' => $summary]);
        return ['status' => $status, 'summary' => $summary];
    }
}

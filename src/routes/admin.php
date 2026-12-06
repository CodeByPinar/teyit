<?php
declare(strict_types=1);

use Teyit\Audit;
use Teyit\Auth;
use Teyit\Db;
use Teyit\Glpi;
use Teyit\Ldap;
use Teyit\Mailer;
use Teyit\Sod;
use Teyit\Sync;
use Teyit\View;

return [
    // ---------------------------------------------------------------- Bağlantılar (dizin, GLPI, e-posta)
    ['GET', '/integrations', static function () {
        Auth::require('edit');
        return View::render('integrations', [
            'title' => 'Bağlantılar',
            'ldap' => Ldap::status(), 'glpi' => Glpi::enabled(), 'mail' => Mailer::transport(),
            'runs' => Db::all('SELECT r.*, u.name AS user_name FROM sync_runs r LEFT JOIN users u ON u.id = r.started_by ORDER BY r.id DESC LIMIT 15'),
            'mails' => Db::all('SELECT * FROM mail_log ORDER BY id DESC LIMIT 15'),
        ]);
    }],

    ['POST', '/integrations/ldap/test', static function () {
        Auth::require('admin');
        guard(static function () {
            try {
                $r = Ldap::directory()->probe();
                flash('ok', "Dizine bağlanıldı ({$r['ms']} ms).");
            } catch (\RuntimeException $e) {
                throw new \DomainException('Dizine bağlanılamadı: ' . $e->getMessage());
            }
        }, '/integrations');
    }],

    ['POST', '/integrations/(?<source>ldap|glpi)/sync', static function (string $source) {
        Auth::require('edit');
        guard(static function () use ($source) {
            $r = Sync::run($source);
            if ($r['status'] !== 'ok') {
                throw new \DomainException($r['summary']);
            }
            flash('ok', $r['summary']);
        }, '/integrations');
    }],

    ['POST', '/integrations/mail/test', static function () {
        $u = Auth::require('admin');
        guard(static function () use ($u) {
            try {
                Mailer::send($u['email'], 'Teyit deneme e-postası', "Bu ileti Teyit'in e-posta ayarını denemek için gönderildi.\n");
            } catch (\RuntimeException $e) {
                throw new \DomainException('Gönderilemedi: ' . $e->getMessage());
            }
            Audit::log('mail.test', 'settings', null, ['to' => $u['email']]);
            flash('ok', "Deneme e-postası {$u['email']} adresine gönderildi.");
        }, '/integrations');
    }],

    // ---------------------------------------------------------------- Görev ayrılığı
    ['GET', '/sod', static function () {
        Auth::require('view');
        return View::render('sod', ['title' => 'Görev ayrılığı', 'rules' => Sod::rules(), 'conflicts' => Sod::conflicts(), 'ents' => Sod::entitlementOptions()]);
    }],

    ['POST', '/sod', static function () {
        Auth::require('edit');
        guard(static function () {
            Sod::create(post('name'), (int) post('ent_a'), (int) post('ent_b'), post('description'));
            flash('ok', 'Kural eklendi. Açılacak kampanyalarda çakışan erişimler işaretlenir.');
        }, '/sod');
    }],

    ['POST', '/sod/(?<id>\d+)/toggle', static function (string $id) {
        Auth::require('edit');
        guard(static function () use ($id) {
            Sod::toggle((int) $id);
        }, '/sod');
    }],
];

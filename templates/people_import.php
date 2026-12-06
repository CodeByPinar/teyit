<p class="crumbs"><a href="/people">Kişiler</a> / Personel listesi yükle</p>
<div class="page-head"><div><h1>Personel listesi yükle</h1>
  <p class="muted">İK'dan ya da Active Directory'den alınan listeyi yükleyin. Kaydetmeden önce ne değişeceğini gösteririz; onaylamadan hiçbir şey kaydedilmez.</p></div></div>

<form method="post" action="/people/import" enctype="multipart/form-data" data-stepper data-extra-steps="Kontrol ve onay" class="stepper-form">
  <?= csrf_field() ?>
  <fieldset class="step" data-title="Dosya">
    <legend>1. Dosyayı seçin</legend>
    <label>Personel listesi (CSV) <input type="file" name="file" required accept=".csv,.txt"></label>
    <p class="step-help">Excel'de "Farklı kaydet → CSV UTF-8" ile kaydedin. En fazla 20 MB. Sütunlar aşağıda.</p>
  </fieldset>

  <fieldset class="step" data-title="Kapsam">
    <legend>2. Bu liste tüm çalışanları içeriyor mu?</legend>
    <div class="choice-cards" role="radiogroup" aria-label="Kapsam">
      <label><input type="radio" name="full" value="1" data-group-label="Kapsam"<?= $count ? ' checked' : '' ?>><b>Evet, tam liste</b><small>Listede olmayan kişiler "ayrıldı" olarak işaretlenir. İK'nın aylık tam listesi için bunu seçin.</small></label>
      <label><input type="radio" name="full" value="0" data-group-label="Kapsam"<?= $count ? '' : ' checked' ?>><b>Hayır, yalnızca değişenler</b><small>Listede olanlar eklenir ya da güncellenir; olmayanlara dokunulmaz. Yeni girişler ya da ayrılanlar listesi için.</small></label>
    </div>
    <div class="help-box"><p>Ayrılan kişiyi ayrıca "durum" sütununda <code>Ayrıldı</code> yazarak da bildirebilirsiniz. Active Directory bağlantısı açıksa kişi listesi oradan her gün kendiliğinden güncellenir; <a href="/integrations">Bağlantılar</a>.</p></div>
  </fieldset>

  <div class="btn-row"><button class="btn btn-primary" data-step-submit>Kontrol et →</button></div>
</form>

<details class="card" open>
  <summary>Dosya nasıl olmalı?</summary>
  <p class="small">İlk satır başlık olmalı. Türkçe ya da İngilizce başlıklar tanınır; ayraç virgül ya da noktalı virgül olabilir.</p>
  <table class="list compact">
    <thead><tr><th>Bilgi</th><th>Kabul edilen başlıklar</th><th></th></tr></thead>
    <tbody>
      <tr><td>Ad soyad</td><td><code>ad_soyad</code>, <code>Ad Soyad</code>, <code>name</code>, <code>displayName</code></td><td>Zorunlu</td></tr>
      <tr><td>Kullanıcı adı / e-posta</td><td><code>kullanici_adi</code>, <code>sAMAccountName</code>, <code>eposta</code>, <code>mail</code></td><td>En az biri zorunlu</td></tr>
      <tr><td>Yönetici</td><td><code>yonetici</code>: yöneticinin kullanıcı adı, e-postası ya da sicili</td><td>Önerilir: kampanyada kararı yönetici verir</td></tr>
      <tr><td>Durum</td><td><code>durum</code>: <code>Çalışıyor</code> / <code>Ayrıldı</code> / <code>Pasif</code></td><td>Boşsa çalışıyor sayılır</td></tr>
      <tr><td>Diğer</td><td><code>birim</code>, <code>unvan</code>, <code>sicil</code>, <code>ayrilis_tarihi</code></td><td>İsteğe bağlı</td></tr>
    </tbody>
  </table>
  <p class="small muted">Örnek:</p>
  <pre class="pre small">ad_soyad;kullanici_adi;eposta;birim;unvan;yonetici;durum
Ayşe Demir;ademir;ayse.demir@kurum.local;Muhasebe;Müdür;;Çalışıyor
Mehmet Kaya;mkaya;mehmet.kaya@kurum.local;Muhasebe;Uzman;ademir;Çalışıyor</pre>
</details>

<?php if ($imports): ?>
<section class="card">
  <h2>Önceki yüklemeler</h2>
  <table class="list compact">
    <thead><tr><th>Kod</th><th>Dosya</th><th>Kaynak</th><th class="num">Yeni</th><th class="num">Güncellenen</th><th class="num">Ayrıldı</th><th>Kim, ne zaman</th></tr></thead>
    <tbody>
    <?php foreach ($imports as $i): ?>
      <tr><td class="code small"><?= e($i['code']) ?></td><td class="small"><?= e($i['file_name'] ?? '—') ?></td><td class="small"><?= e(\Teyit\Teyit::SOURCES[$i['source']] ?? $i['source']) ?></td>
        <td class="num"><?= (int) $i['added'] ?></td><td class="num"><?= (int) $i['changed'] ?></td><td class="num"><?= (int) $i['removed'] ?></td>
        <td class="small"><?= e($i['user_name'] ?? 'otomatik') ?> · <?= e(fmt_date($i['created_at'], true)) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>
<?php endif; ?>

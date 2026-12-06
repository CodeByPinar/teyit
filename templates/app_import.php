<?php $id = (int) $a['id']; ?>
<p class="crumbs"><a href="/apps">Sistemler</a> / <a href="/apps/<?= $id ?>"><?= e($a['name']) ?></a> / Erişim listesi yükle</p>
<div class="page-head"><div><h1>Erişim listesi yükle: <?= e($a['name']) ?></h1>
  <p class="muted">Sistemden alınan "hangi hesap hangi yetkiye sahip" listesi. Kaydetmeden önce ne değişeceğini gösteririz.</p></div></div>

<form method="post" action="/apps/<?= $id ?>/import" enctype="multipart/form-data" class="card stack">
  <?= csrf_field() ?>
  <label>Erişim listesi (CSV) <input type="file" name="file" required accept=".csv,.txt"></label>
  <div class="help-box">
    <p><b>Liste her zaman tam olmalı.</b> Dosyada olmayan erişimler "kaldırıldı" sayılır. Kaldırılmasına karar verilmiş erişim dosyada yoksa karar "doğrulandı" olur. Bu yüzden sistemin tüm hesaplarını içeren listeyi yükleyin, yalnızca değişenleri değil.</p>
  </div>
  <div class="btn-row"><button class="btn btn-primary">Kontrol et →</button></div>
</form>

<details class="card" open>
  <summary>Dosya nasıl olmalı?</summary>
  <p class="small">Her satır bir hesap ve bir yetki. Bir hesabın birden çok yetkisi varsa ya ayrı satırlara yazın ya da aynı hücrede <code>|</code> ile ayırın.</p>
  <table class="list compact">
    <thead><tr><th>Bilgi</th><th>Kabul edilen başlıklar</th><th></th></tr></thead>
    <tbody>
      <tr><td>Hesap</td><td><code>hesap</code>, <code>kullanici_adi</code>, <code>username</code>, <code>login</code></td><td>Zorunlu</td></tr>
      <tr><td>Yetki</td><td><code>yetki</code>, <code>rol</code>, <code>grup</code>, <code>profil</code></td><td>Zorunlu</td></tr>
      <tr><td>Kişi</td><td><code>eposta</code>, <code>sicil</code>, <code>kisi</code>: hesap adı personel listesindeki kullanıcı adıyla aynı değilse</td><td>İsteğe bağlı</td></tr>
      <tr><td>Son giriş</td><td><code>son_giris</code>, <code>lastLogon</code> (gg.aa.yyyy, yyyy-aa-gg ya da AD zaman damgası)</td><td>Önerilir: kullanılmayan hesaplar bulunur</td></tr>
      <tr><td>Diğer</td><td><code>durum</code> (Aktif / Pasif), <code>ayricalikli</code> (evet / hayır)</td><td>İsteğe bağlı</td></tr>
    </tbody>
  </table>
  <p class="small muted">Örnek:</p>
  <pre class="pre small">hesap;yetki;son_giris;durum
ademir;Muhasebe Müdürü|Onaylayıcı;02.12.2026;Aktif
mkaya;Muhasebe Kullanıcı;28.11.2026;Aktif
stajyer01;Muhasebe Kullanıcı;14.03.2026;Aktif</pre>
  <p class="small muted">Hesap, personel listesiyle kullanıcı adı, e-posta ya da sicil üzerinden eşleştirilir. Eşleşmeyenler "sahipsiz" olarak işaretlenir.</p>
</details>

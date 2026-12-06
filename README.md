<div align="center">

# Teyit

**Erişim gözden geçirme aracı**

Personel listesi · Sistem erişim listeleri · Yönetici onayı · Kaldırmanın doğrulanması

[![CI](https://github.com/CodeByPinar/teyit/actions/workflows/ci.yml/badge.svg)](https://github.com/CodeByPinar/teyit/actions/workflows/ci.yml) ![Sürüm](https://img.shields.io/badge/s%C3%BCr%C3%BCm-0.1.0-0f766e) ![PHP](https://img.shields.io/badge/PHP-8.3-777bb4?logo=php&logoColor=white) ![MariaDB](https://img.shields.io/badge/MariaDB-10.11-003545?logo=mariadb&logoColor=white) ![Ubuntu](https://img.shields.io/badge/Ubuntu-24.04_LTS-e95420?logo=ubuntu&logoColor=white) [![Lisans](https://img.shields.io/badge/lisans-MIT-0f766e)](LICENSE)

<br>

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/screenshots/panel-dark.png">
  <img src="docs/screenshots/panel-light.png" alt="Teyit paneli: ayrılan kişilerin erişimi, sahipsiz hesaplar, açık kampanya ve kaldırılmayı bekleyen erişimler">
</picture>

<sub>Panel. Görüntüler GitHub temanıza göre açık ya da koyu gelir.</sub>

</div>

<br>

Kimin hangi sistemde hangi yetkiye sahip olduğunu düzenli aralıklarla gözden geçirmek için. Personel listesi ile sistemlerin erişim listelerini eşleştirir; ayrılmış kişilerin hesaplarını, kimseye ait olmayan hesapları, ayrıcalıklı ve uzun süredir kullanılmayan yetkileri işaretler. Her erişimi kişinin yöneticisine (ya da sistem sahibine) "kalsın mı, kaldırılsın mı?" diye sorar. Kaldırılmasına karar verilen erişim, sistemin bir sonraki erişim listesinde görünmezse "doğrulandı" sayılır. Kampanya sonunda denetçiye verilecek imzalı rapor çıkar.

ISO 27001 A.5.15 / A.5.18, KVKK teknik tedbirleri ve SOX benzeri denetimlerde istenen "periyodik erişim gözden geçirme" kanıtını üretir.

PHP 8.3 + MariaDB ile yazıldı. Framework, Composer bağımlılığı ve CDN yok. Ubuntu Server 24.04 üzerinde tek komutla kurulur.

> **Kullanım kılavuzu:** [Teyit-Kullanim-Kilavuzu.pdf](docs/kilavuz/Teyit-Kullanim-Kilavuzu.pdf) (32 sayfa, A4). Kavramlar, roller, listelerin yüklenmesi, risk işaretleri, kampanya açma, yöneticiler için karar verme, kaldırma ve doğrulama, rapor, bağlantılar, önerilen çalışma düzeni ve sık sorulan sorular.

## İçindekiler

- [Ne yapar](#ne-yapar)
- [Ekranlar](#ekranlar)
- [Nasıl çalışır](#nasıl-çalışır)
- [Kurulum](#kurulum)
- [Bağlantılar: Active Directory, GLPI, e-posta](#bağlantılar-active-directory-glpi-e-posta)
- [CSV biçimleri](#csv-biçimleri)
- [Testler](#testler)
- [Güvenlik](#güvenlik)
- [Sınırlar](#sınırlar)

## Ne yapar

| | |
|---|---|
| **Personel listesi** | İK'dan ya da Active Directory'den: kim çalışıyor, kim ayrıldı, yöneticisi kim. CSV ile ya da her sabah dizinden. |
| **Erişim listeleri** | Her sistem için "hangi hesap, hangi yetki, son giriş". CSV / Excel, Active Directory grupları ya da GLPI profilleri. |
| **Eşleştirme** | Hesaplar kullanıcı adı, e-posta ya da sicil ile kişiye bağlanır. Bağlanamayan hesap "sahipsiz" olur. |
| **Risk işaretleri** | Ayrılan kişi · sahipsiz hesap · görev ayrılığı çakışması · ayrıcalıklı yetki · kullanılmayan hesap · sistemde kapalı hesap · önceki kampanyada olmayan erişim. |
| **Kampanya** | Seçilen sistemlerin erişimleri o anki haliyle kopyalanır ve gözden geçirenlere dağıtılır. Açmadan önce kimin kaç erişime bakacağı görünür. |
| **Karar** | Gözden geçiren her erişim için "kalsın" ya da "kaldırılsın" der. Riskli işaretli erişim yalnızca yazılı gerekçeyle korunabilir. Kimse kendi erişimine karar veremez. |
| **Kaldırma** | "Kaldırılsın" denen erişim sistem sahibinin listesine düşer. Sahip kaldırdığını not düşer; sistemin sonraki listesinde erişim yoksa kayıt kendiliğinden doğrulanır. |
| **Görev ayrılığı** | Aynı kişide olmaması gereken yetki çiftleri (ör. ödeme girişi + ödeme onayı). Sistemler arası da tanımlanabilir. |
| **Rapor** | Kapsam, yöntem, özet, sistem ve gözden geçiren bazında sayılar, kaldırma kararları ve gerekçeyle korunan riskli erişimler. Yazdırılır ya da PDF olarak kaydedilir. |
| **E-posta** | Kampanya açılışı, hatırlatmalar, kaldırma bildirimi ve yeni gözden geçirenlere parola belirleme bağlantısı (SMTP). |
| **Denetim izi** | Her karar, yükleme, ayar değişikliği ve giriş kaydedilir. Kayıtlar uygulamadan silinemez. |

## Ekranlar

### Gözden geçirenin ekranı

Yönetici yalnızca kendisine sorulan erişimleri görür, kişi kişi gruplanmış olarak. Tek tek ya da toplu karar verebilir.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/screenshots/incelemelerim-dark.png">
  <img src="docs/screenshots/incelemelerim-light.png" alt="Gözden geçirmelerim: kişi bazında gruplanmış erişimler, kalsın / kaldırılsın düğmeleri, toplu karar çubuğu">
</picture>

### Kampanya

İlerleme, gözden geçiren bazında durum, risk işaretleri ve son gün.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/screenshots/kampanya-dark.png">
  <img src="docs/screenshots/kampanya-light.png" alt="Kampanya sayfası: ilerleme, kalsın ve kaldırılsın sayıları, gözden geçirenler tablosu, risk işaretleri">
</picture>

<details>
<summary><b>Kampanyayı açmadan önce</b></summary>
<br>

Taslak kampanyada kaç erişimin kime gideceği, kaç riskli erişim olduğu ve gözden geçireni bulunamayan erişim olup olmadığı görünür.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/screenshots/kampanya-taslak-dark.png">
  <img src="docs/screenshots/kampanya-taslak-light.png" alt="Taslak kampanya: açılırsa kaç erişim, kaç gözden geçiren, kaç riskli erişim">
</picture>
</details>

<details>
<summary><b>Kampanya raporu</b></summary>
<br>

<img src="docs/screenshots/rapor-light.png" alt="Erişim gözden geçirme raporu: kapsam, yöntem, özet tablo, sistem bazında sayılar, kaldırma kararları">
</details>

### Kaldırılacak erişimler

Sistem sahibi kendi sistemindeki "kaldırılsın" kararlarını görür ve ne yaptığını yazar.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/screenshots/kaldirilacaklar-dark.png">
  <img src="docs/screenshots/kaldirilacaklar-light.png" alt="Kaldırılacak erişimler: sistem, kişi, karar, durum ve 'kaldırdım' bildirimi">
</picture>

<details>
<summary><b>Kişi, sistem, görev ayrılığı, yükleme, bağlantılar</b></summary>
<br>

**Kişi:** güncel erişimler ve geçmiş kararlar. Ayrılan kişide erişim duruyorsa uyarı çıkar.

<img src="docs/screenshots/kisi-light.png" alt="Kişi sayfası: ayrılmış ama iki erişimi duran kişi, gözden geçirme geçmişi">

**Sistem:** erişim listesi, işaretlere göre süzme, bekleyen kaldırmalar.

<img src="docs/screenshots/sistem-dark.png" alt="Sistem sayfası: Active Directory grupları, hesaplar, son giriş tarihleri">

**Görev ayrılığı:** kurallar ve şu anki çakışmalar.

<img src="docs/screenshots/gorev-ayriligi-light.png" alt="Görev ayrılığı kuralları ve çakışan kişiler">

**Personel listesi yükleme:** dosya kaydedilmeden önce ne değişeceği gösterilir.

<img src="docs/screenshots/personel-onay-light.png" alt="Personel listesi önizlemesi: yeni kişi, güncellenecek kişi, durumu değişecek kişiler">

**Bağlantılar:** dizin, GLPI ve e-posta ayarlarının durumu, eşitleme geçmişi.

<img src="docs/screenshots/baglantilar-light.png" alt="Bağlantılar sayfası: Active Directory, GLPI, e-posta durumları">
</details>

## Nasıl çalışır

```
 Personel listesi ─┐
 (CSV / AD)        │      ┌──────────────┐     ┌──────────────┐     ┌───────────────┐
                   ├────► │ Eşleştirme + │ ──► │   Kampanya   │ ──► │  Kaldırılacak │
 Erişim listeleri ─┘      │   işaretler  │     │ (kopya alınır│     │   erişimler   │
 (CSV / AD / GLPI)        └──────────────┘     │  karar verilir)    └───────┬───────┘
        ▲                                      └──────────────┘             │
        └──────────── sonraki liste yüklenince erişim yoksa: doğrulandı ◄───┘
```

1. **Personel listesini yükleyin.** Ayrılan kişiler ve yönetici ilişkileri buradan gelir.
2. **Sistemleri ekleyin** ve her birine bir sahip atayın. Sahip, sahipsiz hesaplara ve yöneticisi olmayan kişilerin erişimlerine bakar; kaldırmaları yapar.
3. **Erişim listelerini yükleyin.** Yüklemeler iki adımlıdır: önce ne değişeceği gösterilir, onaylanınca kaydedilir. Dosyanın sıkıştırılmış kopyası kanıt olarak saklanır.
4. **Kampanyayı açın.** Erişimler o anki haliyle kopyalanır; sonraki yüklemeler kampanyayı değiştirmez. Gözden geçiren kişinin yöneticisidir; yöneticisi yoksa ya da kişi kendisiyse bir üst yöneticiye, o da yoksa sistem sahibine gider. Uygulamada hesabı olmayan yöneticiler için "gözden geçiren" hesabı açılır ve parola belirleme bağlantısı gönderilir.
5. **Kararlar verilir.** Son günden önce hatırlatma gider. Kampanya kapanana kadar karar değiştirilebilir.
6. **Kaldırmalar yapılır.** Sistem sahibi kaldırdığını bildirir; sistemin sonraki erişim listesinde hesap ya da yetki yoksa kayıt "doğrulandı" olur.
7. **Kampanya kapatılır, rapor alınır.** Kapanan kampanyadaki kararlar değiştirilemez (veritabanı kuralı).

### Roller

| Rol | Yapabilecekleri |
|---|---|
| Gözden geçiren | Yalnızca kendisine sorulan erişimlere karar verir. Sistem sahibiyse kendi sisteminin kaldırmalarını görür. |
| Denetçi | Her şeyi görür, hiçbir şeyi değiştiremez. İç denetim ya da dış denetçi için. |
| Erişim sorumlusu | Liste yükler, sistem ve kural tanımlar, kampanya açar ve kapatır. |
| Yönetici | Hepsi + kullanıcılar, ayarlar, bağlantı testleri. |

## Kurulum

Teyit tek bir Ubuntu Server 24.04 LTS sunucusuna tek betikle kurulur.

### Gereksinimler

| | En az | Önerilen |
|---|---|---|
| İşletim sistemi | Ubuntu Server 24.04 LTS (64 bit) | Aynı, güncel |
| İşlemci / bellek | 1 vCPU / 1 GB | 2 vCPU / 2 GB |
| Disk | 10 GB | 20 GB |
| Ağ | İnternet (yalnızca paket kurulumu için) | Sabit IP ya da DNS kaydı; AD ve GLPI'ya erişim |
| Erişim | `sudo` yetkili kullanıcı | SSH anahtarıyla giriş |

Nginx, PHP-FPM 8.3 (`ldap` eklentisi dahil) ve MariaDB Ubuntu'nun resmî depolarından kurulur.

### 1. Sunucuyu hazırlayın

Boş bir sanal makineye Ubuntu Server 24.04 kurun (2 vCPU, 2 GB bellek, 20 GB disk, OpenSSH açık), sonra güncelleyin:

```bash
sudo apt-get update && sudo apt-get -y upgrade && sudo reboot
```

VirtualBox'ta NAT kullanıyorsanız makine kapalıyken port yönlendirmesi ekleyin; Teyit `https://localhost:8443` adresinden açılır:

```powershell
VBoxManage modifyvm "Teyit-Server" --natpf1 "https,tcp,127.0.0.1,8443,,443"
```

### 2. Teyit'i kurun

```bash
sudo apt-get install -y git
git clone https://github.com/CodeByPinar/teyit.git
cd teyit
sudo ./deploy/install.sh --domain teyit.kurum.local --admin-email ben@kurum.local --admin-name "Ad Soyad"
```

| Seçenek | Açıklama |
|---|---|
| `--domain AD` | Kullanıcıların tarayıcıya yazacağı ad. DNS kaydı yoksa IP adresi de olur |
| `--admin-email E` | İlk yöneticinin e-postası (yalnızca ilk kurulumda) |
| `--admin-name "AD"` | İlk yöneticinin adı |
| `--demo` | Yönetici yerine hayali "Örnek Holding A.Ş." verisini yükler ([aşağıda](#demo)) |
| `--no-tls` | Sertifika üretmez, yalnızca HTTP. Önünde TLS sonlandıran bir yük dengeleyici varsa |
| `--no-firewall` | UFW'ye dokunmaz |

Betik şunları yapar:

1. Paketleri kurar, `teyit` sistem kullanıcısını açar, kodu `root` sahipliğinde `/opt/teyit`'e kopyalar.
2. Biri migration, biri uygulama için iki veritabanı hesabı açar; parolaları `/etc/teyit/config.php` dosyasına (`root:teyit`, 640) yazar. Uygulama hesabının `TRIGGER`, `DROP`, `ALTER` yetkisi yoktur.
3. Tabloları ve koruma tetikleyicilerini kurar.
4. Ayrı bir PHP-FPM havuzu ve Nginx sitesi açar; yalnızca `public/` yayınlanır. Kendinden imzalı sertifika üretir.
5. İki zamanlayıcı kurar: gece yedeği (03:15) ve günlük iş (06:30: dizin ve GLPI eşitlemesi, hatırlatma e-postaları, yarım kalan yüklemelerin silinmesi).
6. İlk yöneticiyi açar ve geçici parolasını ekrana **bir kez** yazar.

Betik tekrar çalıştırılabilir: verilere ve `config.php` dosyasına dokunmaz, kodu günceller ve bekleyen migration'ları uygular.

### 3. İlk giriş

1. DNS kaydı yoksa kendi bilgisayarınızın `hosts` dosyasına `192.168.1.50  teyit.kurum.local` satırını ekleyin.
2. `https://teyit.kurum.local` adresini açın. Sertifika kendinden imzalı olduğu için tarayıcı uyarı verir.
3. Yönetici ilk girişte kurulum sihirbazına gider: kurum adı, kampanya süresi (varsayılan 14 gün), hatırlatma günleri (varsayılan 7, 3, 1) ve iki aşamalı doğrulamanın zorunlu olup olmayacağı. Hepsi sonradan **Ayarlar**'dan değişir.
4. Sağ üstten geçici parolanızı değiştirin ve iki aşamalı doğrulamayı (TOTP) açın.
5. Panelde "Nasıl başlanır?" adımlarını izleyin: personel listesi → sistemler → erişim listeleri → kampanya.

Gerçek sertifika için `/etc/ssl/teyit/teyit.crt` ve `teyit.key` dosyalarını kurumunuzun sertifikasıyla değiştirip `sudo systemctl reload nginx` çalıştırın.

### Demo

```bash
sudo ./deploy/install.sh --domain teyit.local --demo
```

Hayali "Örnek Holding A.Ş." yüklenir: 25 kişi (üçü ayrılmış), 6 sistem (muhasebe, bordro, ERP, VPN, Active Directory, GLPI), 91 erişim, kapanmış bir kampanya ve yarısı karara bağlanmış açık bir kampanya. Sahipsiz hesaplar, görev ayrılığı çakışmaları ve doğrulanmış kaldırmalar bilerek bırakıldı.

| Demo kullanıcısı | Rol |
|---|---|
| `selin.celik@ornek.local` | Yönetici |
| `zeynep.arslan@ornek.local` | Erişim sorumlusu |
| `ayse.demir@ornek.local` | Gözden geçiren (muhasebe sistemi sahibi) |
| `ic.denetim@ornek.local` | Denetçi |

Parola kurulumda rastgele üretilir ve ekrana yazılır. Demo verisi boş olmayan veritabanına yüklenmez.

### Güncelleme

```bash
sudo systemctl start teyit-backup.service      # önce yedek
cd ~/teyit && git pull
sudo ./deploy/install.sh --domain teyit.kurum.local
```

### Dizinler

| Yol | İçerik | Sahip / izin |
|---|---|---|
| `/opt/teyit` | Kod | `root`, uygulama yazamaz |
| `/etc/teyit/config.php` | Veritabanı parolaları, bağlantı ayarları | `root:teyit` 640 |
| `/var/lib/teyit/imports` | Yüklenen listelerin sıkıştırılmış kopyaları (kanıt) | `teyit` 750 |
| `/var/lib/teyit/pending` | Onay bekleyen yüklemeler (bir gün sonra silinir) | `teyit` 750 |
| `/var/backups/teyit` | Gece yedekleri (14 gün) | `root` 700 |

### Yedek ve geri dönüş

Her gece veritabanı (tetikleyicilerle) ve `imports` klasörü yedeklenir, `SHA256SUMS` üretilir.

```bash
cd /var/backups/teyit/YYYYMMDD-HHMMSS
sha256sum -c SHA256SUMS
gunzip -c teyit.sql.gz | sudo mariadb teyit
sudo tar -C /var/lib/teyit -xf imports.tar
```

Yedekler kişi adları ve yetki bilgisi içerir; sunucu dışına şifreli olarak kopyalayın.

### Sorun giderme

| Belirti | Çözüm |
|---|---|
| Betik `Could not get lock` diyor | Ubuntu arka planda güncelleme yapıyor; birkaç dakika sonra yeniden çalıştırın |
| `502 Bad Gateway` | `sudo systemctl status php8.3-fpm` |
| Girişten sonra yine giriş sayfası | HTTPS ile açın; `--no-tls` kurulumda `secure_cookies` değerini `false` yapın |
| Dizin kullanıcısı giremiyor | **Bağlantılar → Bağlantıyı dene**; `journalctl -u php8.3-fpm` |
| E-posta gitmiyor | **Bağlantılar → Kendime deneme e-postası gönder**; hata metni "Son e-postalar" tablosunda görünür |
| Yönetici parolası unutuldu | `sudo -u teyit php /opt/teyit/bin/create-user.php yeni@kurum.local "Ad Soyad" admin` ile yeni yönetici açıp eskisini sıfırlayın |

## Bağlantılar: Active Directory, GLPI, e-posta

Ayarlar `/etc/teyit/config.php` dosyasındadır; parola ve belirteçler veritabanına yazılmaz. Değişiklikten sonra yeniden başlatma gerekmez. Durumu **Bağlantılar** sayfasında görürsünüz.

### Active Directory / LDAP

```php
'ldap' => [
    'enabled'       => true,                        // kurum parolasıyla giriş
    'uri'           => 'ldaps://dc1.kurum.local',   // ldaps:// ya da starttls => true zorunlu
    'base_dn'       => 'DC=kurum,DC=local',
    'bind_dn'       => 'CN=svc-teyit,OU=Servis,DC=kurum,DC=local',
    'bind_password' => '...',
    'role_map'      => [
        'CN=Teyit-Yonetici,OU=Gruplar,DC=kurum,DC=local' => 'admin',
        'CN=Teyit-Sorumlu,OU=Gruplar,DC=kurum,DC=local'  => 'editor',
        'CN=Teyit-Denetci,OU=Gruplar,DC=kurum,DC=local'  => 'viewer',
    ],
    'sync_people'   => true,                        // personel listesi dizinden gelsin
    'people_base'   => 'OU=Personel,DC=kurum,DC=local',
    'sync_groups'   => true,                        // gruplar "Active Directory" sistemi olarak gözden geçirilsin
    'group_base'    => 'OU=Gruplar,DC=kurum,DC=local',
],
```

- Servis hesabının yalnızca okuma yetkisi olması yeterlidir.
- Kişiler `sAMAccountName`, `mail`, `title`, `department`, `employeeID`, `manager` alanlarından gelir. Devre dışı hesaplar "hesabı kapalı" olur.
- Gruplar yalnızca `group_base` altından ve doğrudan üyelikle alınır (iç içe gruplar açılmaz). `Domain Admins` gibi gruplar ayrıcalıklı sayılır.
- Hiçbir role eşlenmeyen dizin kullanıcısı, yalnızca kampanyada gözden geçiren olarak hesabı açılmışsa girebilir.
- Yerel hesaplar her zaman yerel parolayla girer; dizine ulaşılamazsa yönetici hesabı çalışır.

### GLPI

GLPI kullanıcıları ve profilleri ("Super-Admin (Kök birim)" gibi) "GLPI" sistemi olarak gözden geçirilir. Yalnızca okuma yapılır.

1. GLPI'da **Kurulum → Genel → API**: REST API'yi açın, bir API istemcisi ekleyin, uygulama belirtecini alın.
2. Yalnızca okuma yetkili bir kullanıcının **kişisel API belirtecini** alın.
3. `config.php`:

```php
'glpi' => [
    'enabled'    => true,
    'url'        => 'https://glpi.kurum.local/apirest.php',
    'app_token'  => '...',
    'user_token' => '...',
    'privileged_profiles' => ['Super-Admin', 'Admin'],
],
```

### E-posta (SMTP)

```php
'mail' => [
    'transport'  => 'smtp',          // smtp | log (yalnızca kayda yazar) | off
    'host'       => 'smtp.kurum.local',
    'port'       => 587,
    'encryption' => 'starttls',      // starttls | tls (465) | none
    'username'   => 'teyit@kurum.local',
    'password'   => '...',
    'from'       => 'teyit@kurum.local',
    'from_name'  => 'Teyit',
],
'base_url' => 'https://teyit.kurum.local',   // e-postadaki bağlantılar için
```

Giden e-postalar: kampanya açılışı (her gözden geçirene kaç erişim beklediği), son günden önce hatırlatma, kaldırma kararları (sistem sahibine), yeni gözden geçirene parola belirleme bağlantısı. Parola hiçbir zaman e-postayla gitmez. Her gönderim sonucu **Bağlantılar** sayfasında görünür.

## CSV biçimleri

Ayraç (`;` ya da `,`) ve kodlama (UTF-8 ya da Windows-1254) kendiliğinden tanınır. Tarih `31.12.2026` ya da `2026-12-31` olabilir. Başlıklar Türkçe ya da İngilizce olabilir; büyük/küçük harf ve sütun sırası önemli değildir. Excel'de "CSV UTF-8" olarak kaydetmeniz yeterlidir.

### Personel listesi

| Sütun | Kabul edilen başlıklar | |
|---|---|---|
| Kullanıcı adı | `kullanici_adi`, `username`, `samaccountname` | Kullanıcı adı, e-posta ya da sicilden biri zorunlu |
| E-posta | `eposta`, `email`, `mail` | |
| Ad soyad | `ad_soyad`, `name`, `displayname` | Zorunlu |
| Unvan | `unvan`, `gorev`, `title` | |
| Birim | `birim`, `departman`, `department` | |
| Sicil | `sicil`, `employee_no`, `employeeid` | |
| Yönetici | `yonetici`, `amir`, `manager` | Yöneticinin kullanıcı adı, e-postası ya da sicili |
| Durum | `durum`, `status` | `Çalışıyor` / `Ayrıldı` / `Pasif` (hesabı kapalı); boşsa çalışıyor |
| Ayrılış tarihi | `ayrilis_tarihi`, `cikis_tarihi`, `left_on` | |

```csv
ad_soyad;kullanici_adi;eposta;birim;unvan;yonetici;durum
Ayşe Demir;ayse.demir;ayse.demir@kurum.local;Muhasebe;Muhasebe Müdürü;hakan.yildiz;Çalışıyor
Mehmet Kaya;mehmet.kaya;mehmet.kaya@kurum.local;Muhasebe;Muhasebe Uzmanı;ayse.demir;Ayrıldı
```

Yüklerken "tam liste" seçilirse listede olmayan kişiler "ayrıldı" yapılır; seçilmezse yalnızca listedekiler güncellenir.

### Erişim listesi

| Sütun | Kabul edilen başlıklar | |
|---|---|---|
| Hesap | `hesap`, `kullanici_adi`, `account`, `username`, `login` | Zorunlu |
| Yetki | `yetki`, `rol`, `grup`, `profil`, `role`, `group` | Zorunlu. Bir hesapta birden çok yetki `\|` ile ayrılabilir |
| Kişi | `kisi`, `eposta`, `sicil`, `owner` | Hesap adı kişiyle eşleşmiyorsa |
| Son giriş | `son_giris`, `last_login`, `lastlogon` | "Kullanılmıyor" işareti için |
| Durum | `durum`, `status`, `enabled` | `Aktif` / `Pasif` |
| Ayrıcalıklı | `ayricalikli`, `privileged`, `admin` | `evet` / `1`. Yetki ilk görüldüğünde işaretlenir; sonradan sistem sayfasından değiştirilir |

```csv
hesap;yetki;son_giris;durum
ademir;Muhasebe Müdürü|Onaylayıcı;02.12.2026;Aktif
logo_admin;Sistem Yöneticisi;19.07.2026;Aktif
```

Erişim listesi her zaman sistemin **tam** listesidir: listede olmayan erişimler "kaldırıldı" sayılır ve bekleyen kaldırma kararları doğrulanır. Aynı dosya iki kez yüklenmez.

## Testler

Testler gerçek bir MariaDB veritabanında çalışır:

```sql
CREATE DATABASE teyit_test CHARACTER SET utf8mb4 COLLATE utf8mb4_turkish_ci;
CREATE USER 'teyit_test_migrate'@'127.0.0.1' IDENTIFIED BY 'migrate-test-pass';
GRANT CREATE, ALTER, DROP, INDEX, REFERENCES, TRIGGER, SELECT, INSERT, UPDATE, DELETE ON teyit_test.* TO 'teyit_test_migrate'@'127.0.0.1';
CREATE USER 'teyit_test_app'@'127.0.0.1' IDENTIFIED BY 'app-test-pass';
GRANT SELECT, INSERT, UPDATE, DELETE ON teyit_test.* TO 'teyit_test_app'@'127.0.0.1';
```

```bash
TEYIT_CONFIG=tests/config.test.php php tests/run.php
```

109 test: personel ve erişim içe aktarma (ön izleme, eşleştirme, ayrılanlar), risk işaretleri, görev ayrılığı, kampanya akışı ve veritabanı kuralları (kendi erişimine karar verememe, gerekçesiz riskli "kalsın", kapalı kampanyada değişiklik), kaldırmanın doğrulanması, davet bağlantısı, sahte dizin ve sahte GLPI ile eşitleme, demo verisi ve tüm sayfaların her rolle açılması. GitHub Actions her push'ta testleri çalıştırır ve kurulum betiğini temiz bir Ubuntu 24.04'te dener.

<details>
<summary>Klasörler</summary>

```
bin/         migrate, create-user, seed-demo, daily
database/    migration'lar (tablolar, tetikleyiciler)
deploy/      install.sh, backup.sh, nginx, php-fpm, systemd
docs/        ekran görüntüleri ve kullanım kılavuzu (PDF)
public/      index.php ve statik dosyalar
src/         alan sınıfları, LDAP, GLPI, SMTP ve route'lar
templates/   sayfa şablonları
tests/       entegrasyon testleri
```
</details>

## Güvenlik

- Uygulama hesabı veritabanında yalnızca SELECT/INSERT/UPDATE/DELETE yapabilir. İş kuralları (kapalı kampanya değişmez, kendi erişimine karar verilmez, riskli erişim gerekçesiz korunmaz, denetim izi silinmez) tetikleyicilerdedir; uygulamada bir hata olsa da çiğnenemez.
- LDAP bağlantısı yalnızca `ldaps://` ya da StartTLS ile kurulur; boş parolayla bağlanma reddedilir, kullanıcı adı filtreye kaçışlanarak girer.
- Dizin, GLPI ve SMTP parolaları yalnızca `config.php` dosyasındadır.
- Davet bağlantıları tek kullanımlık ve sürelidir; veritabanında yalnızca özetleri tutulur.
- Sıkı CSP (satır içi script ve stil yok), CSRF koruması, HSTS, `X-Frame-Options: DENY`. CSV dışa aktarımda formül olarak çalışabilecek hücreler kaçışlanır.
- Parolalar `password_hash` ile saklanır, giriş denemeleri sınırlanır, iki aşamalı doğrulama zorunlu tutulabilir. Telefonunu kaybeden kullanıcının doğrulamasını yönetici sıfırlayabilir.

## Sınırlar

- Erişimi kendisi kaldırmaz; kaldırmayı sistem sahibi yapar, Teyit sonraki listeyle doğrular.
- AD iç içe grupları açılmaz; yalnızca doğrudan üyelik okunur.
- GLPI dışındaki sistemler için erişim listesi CSV ile yüklenir.
- Tek kurum içindir; çok kiracılı değildir.

## Lisans

MIT. Bkz. [LICENSE](LICENSE).

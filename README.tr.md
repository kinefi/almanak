# Almanak (WordPress Eklentisi)

[English](README.md) | **Türkçe**

[![Sürüm](https://img.shields.io/github/v/release/kinefi/almanak?label=S%C3%BCr%C3%BCm)](https://github.com/kinefi/almanak/releases/latest)
[![Testler](https://github.com/kinefi/almanak/actions/workflows/tests.yml/badge.svg)](https://github.com/kinefi/almanak/actions/workflows/tests.yml)
[![Güvenlik](https://github.com/kinefi/almanak/actions/workflows/security.yml/badge.svg)](https://github.com/kinefi/almanak/actions/workflows/security.yml)
![WordPress 7.0+](https://img.shields.io/badge/WordPress-7.0%2B-21759b?logo=wordpress&logoColor=white)
![PHP 8.3+](https://img.shields.io/badge/PHP-8.3%2B-777bb4?logo=php&logoColor=white)
[![Lisans: GPL v3](https://img.shields.io/badge/Lisans-GPLv3-blue)](LICENSE)

Yıllık almanakları hazırlayıp yayımlamak için WordPress eklentisi. Her almanak "Almanak" kategorisinde (ya da seçtiğiniz kategoride) veya alt kategorilerinde normal bir yazıdır; bölüm, sayı kartı, tablo, grafik, kronoloji ve arşiv bloklarıyla yazılır, `/almanaklar/` adresindeki dizinde listelenir. Hazır HTML almanaklar düzenlenebilir yazılara dönüştürülebilir.

> **Durum:** yazma, HTML dönüştürme, dizin, iki görünüm ve görsel büyütme çalışıyor. Değişiklikler için [CHANGELOG](CHANGELOG.md).

## Özellikler

- **Almanaklar yazıdır:** hem **Yazılar** altında hem **Yazılar → Almanaklar** listesinde görünür, sitenizin adres yapısını kullanır, RSS akışında yer alır ve WP Statistics tarafından diğer yazılar gibi sayılır.
- **Yeni almanak:** kategori ve yedi bölümlük iskelet hazır gelir.
- **Bloklar:** bölüm, sayı kartları, tablo, grafik, kronoloji, kart ızgarası, okuma, arşiv, dipnotlar ve dizin. Kronoloji ve arşivde filtreleme ve arama yapılabilir.
- **HTML yükleme:** dosyaları ortam kütüphanesinden ya da bilgisayarınızdan seçip düzenlenebilir bloklara dönüştürün veya sayfayı olduğu gibi bırakın. Tanınmayan parçalar "Özel HTML" olarak kalır ve sonuçta listelenir.
- **Eski adresler:** dönüştürülen dosyaların birbirine bağlantıları yenilenir, eski yükleme adresleri yazıya yönlendirilir (301).
- **Dizin:** `/almanaklar/` sayfası kendiliğinden oluşur. En üstte kategori açıklaması (içindeki banner ile) gösterilir. Editörler orada yayımlanmamış almanakları da etiketli olarak görür.
- **Okuma:** bölüm menüsü, başlığın altında o yılın diğer almanakları, önceki ve sonraki bağlantıları, görseller için büyütme penceresi.
- **Görünüm:** site teması (varsayılan) ya da Almanak tasarımı; tüm site için veya almanak başına. Fontlar temadan gelir.
- **Güncelleme bildirimi:** WordPress, GitHub'daki yeni sürümleri **Eklentiler** ekranında sunar ([Güncellemeler](#güncellemeler)).
- **Türkçe ve İngilizce** arayüz.

## Gereksinimler

- WordPress 7.0 veya üzeri
- PHP 8.3 veya üzeri

## Kurulum

1. [Son sürümden](https://github.com/kinefi/almanak/releases/latest) (**Assets** bölümü) `almanak-X.Y.Z.zip` dosyasını indirin ve **Eklentiler → Yeni Ekle → Eklenti Yükle** ile yükleyin.
2. **Almanak** eklentisini etkinleştirin.
3. **Yazılar → Almanaklar** listesinde **Almanak Ekle** ile yazmaya başlayın ya da hazır HTML dosyaları için **Almanak Yükle** düğmesini kullanın.
4. **Almanak künyesi** panelinden yılı, inceleme dönemini ve yayıncıyı girin. Özet, başlığın altında görünür.

## Bilinmesi gerekenler

- Almanak kategorisi **Ayarlar → Okuma** altından değiştirilebilir. Değiştirmek yazıları taşımaz.
- Almanaklar ana sayfadaki son yazılar arasında görünmez. Ana sayfada almanak kategorisini seçen bir blok ya da liste onları gösterir.
- Almanaklarda yazar ve tarih gösterilmez.
- HTML yalnızca "filtrelenmemiş HTML" (`unfiltered_html`) yetkisi olanlar tarafından yüklenebilir.
- Aynı adlı dosyayı yeniden yüklemek almanağın **içeriğini dosyadakiyle değiştirir**; editörde yaptığınız değişiklikler kaybolur.
- Olduğu gibi bırakılan sayfa kendi tasarımıyla gösterilir; tema uygulanmaz.
- Almanak tasarımında yalnızca blok temaların bildirdiği fontlar kullanılabilir; klasik temalarda sistem fontu kullanılır.
- Başka sitelerdeki görseller orada kalır. Dosyaya gömülü görseller ortam kütüphanesine kaydedilir.
- Eklentiyi silmek almanakları silmez; onlar sizin yazılarınızdır.

## Güncellemeler

Eklenti günde bir kez GitHub'dan `kinefi/almanak` deposunun son sürümünü sorar. Kurulu sürümden yeniyse WordPress **Eklentiler** ekranında olağan güncelleme bildirimini gösterir ve tek tıkla güncellersiniz; hiçbir şey kendiliğinden kurulmaz. Yalnızca bu depodaki sürümün `almanak-X.Y.Z.zip` dosyası kabul edilir. İstek, User-Agent başlığında eklenti sürümünü ve site adresini gönderir, başka bir şey göndermez. Güncelleme yayımlamak için: sürümü artırın, CHANGELOG girişi ekleyin, sonra `git tag vX.Y.Z && git push origin vX.Y.Z` (sürüm akışı ZIP'i oluşturur).

## Geliştirme

```sh
sh tests/run.sh                  # sözdizimi ve testler, WordPress gerekmez
php tools/extract-strings.php    # languages/almanak.pot dosyasını yeniler
python3 tools/build-catalog.py   # tools/en_US.py'den İngilizce dosyaları üretir
python3 tools/embed-css.py       # almanak.css'ten assets/css/embed.css üretir
```

## Lisans

[GNU General Public License v3.0](LICENSE)

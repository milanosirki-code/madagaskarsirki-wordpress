# Antalya fiyat düzeltmesi — 5 Aralık 2026

Etkinlik 63, seanslar 319 (17.00) ve 320 (19.00), 13 Aralık 2026.
Site çocuk 245 TL, yetişkin 490 TL, aile 2+2 1.200 TL, aile 2+4 1.400 TL.
Gişe çocuk 250 TL, yetişkin 500 TL. Süper 12, kullanıcının açık talimatıyla 2.500 TL kalır.
Süper 12'nin 490 TL tarifesinden türeyen genel 2.250 TL kuralı Antalya'nın bu iki seansında uygulanmaz.

## Değişiklik
Fiyat kuralı doğrulanmış sunucu etkinlik/seans bağlamını isteğe bağlı alır.
Katalog, sepet/ödeme hesaplaması ve yönetim aynı bağlamı gönderir.
Diğer şehir/seans ve eski çağrılar mevcut kuralları kullanır. Tarife, eşleşme, yaş/kişi ve ödeme doğrulama kapıları korunur.

## Veri ve reklam kanıtı
MDG bilet türleri 680–687 ve Woo varyasyonları 15898–15905 eşitlendi.
Özel tablo güncellemesi WPVibe onayı op_e0f199414b8741f5 ile çalıştı, 9 satır etkilendi.
WC varyasyonları kendi REST API'siyle güncellendi; 8/8 fiyat eşleşmesi salt okunur JOIN ile doğrulandı.
Tickera etkinlik15894, ürün açıklamaları15896/15897, blog16546 (içerik/özet/SEO) düzeltildi.
Meta ana, Kepez ek ve kapalı Muratpaşa kopyalarındaki6 reklam fiyat metni düzeltildi.
Bütçe, hedefleme, açık/kapalı durum, afiş ve URL'ler korunur.
Yeni tasarruf: 2+2=270 TL; 2+4=560 TL; Süper12=1.420 TL (site tekli fiyatlarına göre).

## Kontroller
Syntax + mevcut pilot040 regresyonu + yeni Antalya fiyat ve checkout aritmetiği testi.
Canlı smoke: iki seansta çocuk/yetişkin/aile fiyatları, SSS ve Süper12=2.500 TL;
sepete aile 2+2, 2+4 ve Süper12 ekleme; ödeme yapmadan toplam ve kişi dağılımını doğrulama.
Gerçek sipariş/ödeme/iade oluşturulmaz.

## Rollback
Kod: deploy/madagaskar-super12 önceki e5c04a30a7fcfe800ba3eb7abb11ced8d49e5693 commit'i 0.4.2.
Tekli fiyatlar yeni 245/490 kalırken bu kod geri alınırsa Antalya Süper12 otomatik 2.250 TL olur;
bu nedenle geri almada Süper12 Antalya satışını durdurmadan fiyat tutarlılığı ayrıca değerlendirilmelidir.
Veri eski değerleri: çocuk290, yetişkin580, aile1300/1500; MDG ve WC birlikte geri alınır.
Önceden satılmış siparişler, tahsilatlar ve biletler bu görevde değiştirilmez.

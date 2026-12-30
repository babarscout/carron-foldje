# Carron földje

Római kori, böngészős stratégiai játék magyar nyelven. Egy galliai helyőrség parancsnoka vagy: katonákat képzel, ösvényeket derítesz fel, szövetségeket kötsz, hadjáratokat indítasz, és véded a palánkot a barbár betörésektől.

PHP 8.3, SQLite és sima JavaScript. Nincs szükség külső csomagokra vagy MySQL-re.

## Telepítés

1. Telepítsd a [XAMPP](https://www.apachefriends.org/)-ot (PHP 8.3), és engedélyezd a `pdo_sqlite` és az `mbstring` bővítményt.
2. Másold ezt a mappát a `htdocs/carron` helyre.
3. Indítsd el az Apache-ot, és nyisd meg: <http://localhost/carron/>
4. Regisztrálj egy fiókot. Az adatbázisok a `data` mappában maguktól létrejönnek.

Admin jog: írd a felhasználóneved az `auth/owner-config.php` fájlba, majd futtasd: `php auth/bin/grant-admin.php`. Ezután a játékban, a Fejlesztői fülön más játékosnak is adhatsz adminjogot.

A változások listája a `README.txt`, a fejlesztői leírás a `FEJLESZTOI_UTMUTATO.txt` fájlban van.

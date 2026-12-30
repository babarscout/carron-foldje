# Fiókrendszer – előkészítő modul

Ez az első hitelesítési alapréteg. A játék mappájának `auth/` útvonalán (a mappa neve tetszőleges) nyilvános játékosregisztráció, bejelentkezés és kijelentkezés érhető el. Minden nyilvános regisztráció `player` szerepkört kap; szerepkört a regisztráció nem adhat meg.

Az első kérés létrehozza a külön `data/accounts.sqlite` adatbázist, ha az még nem létezik. Ismeretlen vagy hibás meglévő adatbázist nem ír felül. A v1→v2→v3→v4 migráció tranzakciós, adatot nem töröl. Az adatbázis tartalmaz verziózott sémát, felhasználókat, véletlenszerű játékadatbázis-kulcsot, játékadatbázis-provisioning állapotot, szerepkör-változási naplót és tartós próbálkozáskorlátozást. A jelszó hash-elve tárolódik.

## Adminisztrátori szerepkör

Az `auth/owner-config.php` fájlban kell rögzíteni a tulajdonosi felhasználónevet. A CLI eszköz nem fogad fióknevet argumentumként, kizárólag a rögzített tulajdonost ellenőrzi. További adminokat a tulajdonos a játékban, a Fejlesztői fül Játékosok részében jelölhet ki; más admin ezt nem teheti meg.

```text
php auth/bin/grant-admin.php
```

A művelet tranzakcióban frissíti a szerepkört és auditbejegyzést ír. A nyilvános regisztráció soha nem fogad szerepkör-paramétert. Az owner-config tulajdonosnevet első adminjog kiosztása előtt kézzel kell beállítani.

## Próbálkozáskorlátozás és napló

A sikertelen login- és regisztrációs műveletek IP és normalizált felhasználónév HMAC-azonosító alapján tárolódnak az adatbázisban; a korlátozás sessiontörlés után is fennmarad. Login limit: felhasználónévenként 5 és IP-nként 20 sikertelen próbálkozás 15 perc alatt. Regisztráció: felhasználónévenként 3 és IP-nként 10 hibás próbálkozás óránként. A naplózáshoz nem kerül jelszó, hash, CSRF-token vagy sessionazonosító.

Az `accounts.sqlite` fájl a `data/` alatt található. A `data/.htaccess` letiltja a HTTP-hozzáférést; a jelenlegi XAMPP konfigurációban a htdocs könyvtár `AllowOverride All` beállítása engedélyezi ezt. Más webszervernél ennek megfelelő szerveroldali tiltást kell beállítani.

## Fontos átállási korlát

A játék `index.php` ezt a fiókrendszert használja: belépés nélkül a bejelentkezési oldalra irányít. A sikeres új regisztráció tiszta játéksémát seedel a `data/player_games/<game_key>.sqlite` útvonalon. A fájl véletlen staging néven készül, és séma-, seed-, integritás- és külsőkulcs-ellenőrzés után atomikusan kapja meg végleges nevét. A fiók a létrehozás alatt inaktív `provisioning` állapotú, csak a teljes adatbázis elkészülte után aktiválódik. Sikertelen műveletnél a tranzakció visszagörget, a frissen létrehozott fájl pedig eltávolításra kerül. Félbeszakadt folyamat után maradhat nem hivatkozott stagingfájl, de hozzá használható fiók nem jön létre.

A tulajdonosi fiók `legacy_pending` állapotú marad, amíg a külön jóváhagyott mentésmigráció el nem készül. A meglévő `data/carron.sqlite` adatbázist semmilyen automatikus folyamat nem használja sablonként, nem állítja vissza és nem írja át.


### Játékadatbázis-migráció (jelenleg v9)

A parancsnok és a katonák felszerelése közös raktárból jön; a régi `commander_gear` készlet a v9 frissítéskor a raktárba kerül. A régebbi sémájú mentést a játék megnyitáskor automatikusan frissíti (`auth/lib/game-migrations.php`), előtte biztonsági másolatot készít a `data/player_backups/` mappába. Az összes fiók egyszerre is frissíthető a helyi CLI-paranccsal:

`powershell
C:\xampp\php\php.exe auth/bin/migrate-player-games.php
` 

A parancs az aktív fiókokhoz rendelt adatbázisoknál előbb külön biztonsági másolatot készít a data/player_backups/ mappába, majd tranzakcióban alkalmazza a hiányzó sémafrissítéseket. A data/carron.sqlite adatbázishoz nem nyúl.


### Játékadatbázis 2→3 migráció

A v3 személyes 100×100-as hexatérképet, felfedezési állapotot és 24 órás expedíciós táblát ad hozzá. Az aktív játékadatbázis frissítésére ugyanaz a helyi parancs használható:

`powershell
C:\xampp\php\php.exe auth/bin/migrate-player-games.php
` 

A térkép minden játékos saját játékadatbázisában él. Az admin mód a bejelentkezett fiók térképének teljes nézetét és szerkesztését engedélyezi; a felfedezés állapota játékosonként külön marad.

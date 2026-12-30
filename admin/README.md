# Carron földje – adminisztráció

Az adminfelület a játék `index.php`-jétől és a `data/carron.sqlite` adatbázistól elkülönül. Az admin saját adatbázisa: `data/admin.sqlite`.

## Első indítás

1. A XAMPP Apache és PHP környezetében nyisd meg a `/carron/admin/` címet.
2. Ha még nincs adminadatbázis, a rendszer sémaverzió-ellenőrzéssel létrehozza. Meglévő fájlt nem inicializál vagy migrál automatikusan.
3. Az első adminfiókot csak a helyi gépről (127.0.0.1 vagy ::1) lehet létrehozni. Válassz legalább 12 karakteres jelszót.
4. Ezután felhasználónévvel és jelszóval lehet belépni.

Az adatbázis fájlját és a benne tárolt adminfiókot őrizd meg. Költöztetés vagy jövőbeli sémaváltás előtt készíts róla másolatot; az új verziókhoz külön migráció készítendő. Az adminrendszer nem olvassa és nem írja át automatikusan a játékadatbázist.

## Első modul

- Kasztok (adattípusok) létrehozása, szerkesztése, törlése.
- Kasztonként tetszőleges számú osztály létrehozása, szerkesztése, törlése.
- Kaszt- és osztályszintű meződefiníciók; egyedi példányszintű mezők tárolására is van séma.
- Mezőtípusok: szöveg, egész szám, tizedes szám, igen/nem, dátum, lista, kapcsolat, összetett adat.
- Összetett adatmezők almezői, JSON-alapú típusbeállítások és kapcsolati konfiguráció.

A rendszer hitelesített munkamenetet, `HttpOnly`/`SameSite=Strict` munkamenet-sütit, CSRF-tokeneket, prepared statementeket és adatbázis-tranzakciókat használ. A kaszt, osztály és mező törlését a felület megerősíti; az idegen kulcsok a kapcsolódó adminadatokat is tranzakcióban kezelik.

## Séma

Az `admin_migrations` tábla tárolja a sémaverziót. A jelenlegi verzió 1. Ha a `data/admin.sqlite` már létezik, az alkalmazás csak akkor nyitja meg, ha az ismert adminadatbázis és az 1-es sémaverzió; automatikus átalakítást nem végez.

Az `entity_types`, `entity_classes`, `entity_instances`, `field_definitions`, `field_values` és `entity_relations` táblák külön kezelik a definíciókat, példányokat, értékeket és kapcsolatokat. A példányok teljes adatkarbantartó felülete későbbi modul feladata.

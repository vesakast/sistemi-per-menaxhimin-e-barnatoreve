# Raporti Teknik 2 – Databaza, backend-i dhe API

**Projekti:** HerbaBloom – Sistemi për menaxhimin e barnatores bimore
**Studentja:** Vesa Kastrati

## 1. Databaza dhe lidhja me PHP

PHP inicializon lidhjen te `db.php` me PDO:

1. Host-i, emri i databazës dhe përdoruesi lexohen nga variablat `DB_HOST`, `DB_NAME`, `DB_USER` dhe `DB_PASSWORD`.
2. PDO hap lidhjen `mysql:...;charset=utf8mb4`, kthen rezultatet si asociative dhe çaktivizon prepared statements emuluese.
3. Variablat e kërkesës lidhen me `prepare()`/`execute()`; faqet e stafit, storefront-i dhe API-ja përdorin të njëjtin objekt `$pdo`.
4. Gabimi i lidhjes regjistrohet në logun e serverit dhe klientit i kthehet përgjigje e përgjithshme `503`, pa detaje të brendshme.

Sekuenca e porosisë API:

```text
POST /api/orders
  -> rutimi i api/index.php
  -> verifikimi i CSRF, sesionit dhe rolit
  -> validimi i klientit dhe artikujve
  -> transaksion MySQL
  -> INSERT porosi + porosi_items
  -> zbritje nga batch-et e vlefshme + INSERT lëvizjet e stokut
  -> COMMIT dhe përgjigjja JSON 201
```

Në mungesë stoku ose gabim gjatë ruajtjes, transaksioni anulohet. Anulimi kërkon lëvizjet fillestare të shitjes, rikthen sasinë në batch-et origjinale dhe regjistron lëvizje `anullim`.

### Entitetet dhe kufizimet kryesore

Skema `database/schema.sql` përfshin tabelat bazë të stafit, produkteve, stokut dhe porosive (`me_audit_log`, `me_cilesimet`, `me_kategorite`, `me_login_tentativa`, `me_mesazhet`, `me_njoftimet`, `me_njoftimet_lexuara`, `me_otp_kodet`, `me_perdoruesit`, `me_porosi_items`, `me_porosi_statuset`, `me_porosite_online`, `me_produktet`, `me_stoku_batch`, `me_stoku_levizjet`), tabelat e llogarive/ofertave (`me_klientet`, `me_klient_favorites`, `me_klient_preferencat`, `me_klient_login_tentativa`, `me_ofertat`, `me_oferta_items`), si dhe `me_web_design`, `me_user_sessions` dhe pamjen `me_produktet_stoku`. `me_porosite_online` ka kolonën opsionale `klient_id`, që lidh porosinë me llogarinë e klientit.

Lidhjet kryesore të deklaruara janë:

- Kategoria → produktet; produkti → batch-et.
- Porosia → artikujt dhe historiku i statuseve.
- Përdoruesi → porositë si kurier (opsional).
- Artikulli i porosisë → produkti (opsional për ruajtjen e historisë nëse produkti hiqet).
- Batch-i dhe produkti → lëvizjet e stokut.
- Njoftimi/përdoruesi → rreshtat e leximit; përdoruesi → kodet OTP.
- Klienti → porositë (opsionale), të preferuarat dhe preferencat e njoftimeve.
- Oferta → artikujt e ofertës → produktet; një ofertë përbëhet nga një ose më shumë produkte me sasi.

Skema vendos unikësi për `sku`, `slug`, `username`, `kodi_gjurmimit` dhe çiftin produkt/batch. Ka gjithashtu kufizime për çmim jo-negativ dhe sasi pozitive në artikujt e porosisë. `me_produktet_stoku` llogarit `stoku_aktual`, `skadenca_me_e_afert` dhe `statusi_stokut` nga batch-et që nuk kanë skaduar.

> `database/schema.sql` është DDL për instalim të ri: përmban tabelat dhe pamjen, përfshirë kolonën e imazhit për produktet dhe ofertat, por jo rreshta me produkte, porosi, llogari apo kredenciale. Nuk krijon llogari fillestare apo konfigurimin e dyqanit. Për databazat ekzistuese, migrimi `001_customers_and_offers.sql` shton veçoritë e klientëve/ofertave dhe `klient_id` te porositë; migrimi `002_offer_images.sql` shton `me_ofertat.imazhi` kur mungon. Në instalimet ku të dy migrimet janë aplikuar, nuk duhen ekzekutuar përsëri. Skriptet te `database/seeds/` janë të dhëna fillestare për sete dhe varen nga produktet përkatëse në katalog.

Tabela `me_web_design` ruan një konfigurim JSON për draftin dhe një për dizajnin e publikuar, bashkë me përdoruesit dhe kohët e fundit të ruajtjes/publikimit. Për instalimet ekzistuese, `003_visual_design_studio.sql` e krijon këtë tabelë pas migrimeve të nevojshme të mëparshme; ekzekutoje vetëm nëse mungon.

Skema për instalim të ri nuk përfshin tabelat e migrimeve 004 dhe 005: `004_intelligence_center.sql` krijon gjashtë tabelat e Intelligence Center dhe ndryshon pamjen e stokut që të përjashtojë batch-et me recall aktiv; `005_admin_notifications.sql` krijon `me_admin_njoftimet` dhe `me_admin_njoftimet_lexuara`. Tabela `me_user_sessions` përfshihet në skemën bazë; migrimi `006_user_sessions.sql` shërben për databazat ekzistuese ku mungon. Në instalimet e reja, apliko migrimet 004 dhe 005 pas skemës. Në instalimet ekzistuese, kontrollo çdo tabelë/pamje para migrimit dhe apliko vetëm strukturat që mungojnë, pas backup-it. Migrimet nuk përmbajnë të dhëna historike për Intelligence Center.

### Intelligence Center dhe migrimi 004

Pas kontrollit të databazës ekzistuese u konfirmua se nuk kishte struktura për recalls, skenarë simulimi, furnitorë, furnizime ose timeline të detajuar. Prandaj `database/migrations/004_intelligence_center.sql` shton tabelat InnoDB `me_batch_recalls`, `me_simulation_scenarios`, `me_suppliers`, `me_supply_orders`, `me_supply_order_items` dhe `me_activity_replay`, me indekse dhe foreign keys drejt produkteve, përdoruesve, batch-eve dhe furnizimeve. Skema lejon vetëm një recall aktiv për batch.

Migrimi zëvendëson pamjen `me_produktet_stoku`, e cila tani përjashton batch-et me recall aktiv. Rezervimi FEFO në PHP i përjashton po ashtu; ai vazhdon të përdorë transaksionet e porosive ekzistuese, të mos shesë lote të skaduara dhe të regjistrojë lëvizjen për batch-in e përdorur. Pranimi i furnizimit krijon ose shton batch dhe lëvizje `shtim` në një transaksion. Drafti i furnizimit nuk prek stokun. Migrimi 004 është shtesë ndaj `schema.sql`, prandaj duhet aplikuar edhe në instalim të ri që do t'i përdorë këto module.

Migrimi `005_admin_notifications.sql` shton njoftimet për stafin dhe gjendjen e leximit. Migrimi `006_user_sessions.sql` krijon tabelën e sesioneve vetëm në instalimet ekzistuese ku ajo mungon; `schema.sql` e përfshin tashmë për instalim të ri. Pamja e hyrjeve/sesioneve të administratorit është integruar te `admin/perdoruesit.php`; `admin/sesionet.php` është vetëm ridrejtim për URL-të e vjetra.

Para ekzekutimit të migrimit në databazën lokale `herbabloom_db` u krijua backup i plotë: `database/backups/herbabloom_db_before_intelligence_20261124_221751.sql` (dosja përjashtohet nga Git). Migrimi u ekzekutua më 24 nëntor 2026 pas kontrollit të tabelave ekzistuese. Numrat e lexuar pas migrimit ishin: 102 produkte, 100 batch-e, 48 lëvizje, 10 porosi, 25 artikuj porosish dhe 137 hyrje auditimi; nuk u ndryshuan rreshtat ekzistues të biznesit. Tabelat e reja nisën bosh. Nuk u sajuan furnitorë apo furnizime historike, sepse databaza e mëparshme nuk i kishte këto të dhëna.

Detajet e moduleve, formulat e raporteve, filtrat e auditimit dhe procedura e verifikimit janë te [Udhëzuesi i Intelligence Center](intelligence-center.md).

## 2. Backend-i dhe API REST

API-ja gjendet te `api/index.php`; `api/.htaccess` përcjell URL-të te ruteri. Përgjigjet janë JSON dhe përdorin format të njëtrajtshëm gabimi. API-ja përdor sesionin PHP dhe nuk ka nevojë për tabela të veçanta API.

| Metoda/endpoint | Hyrja kryesore | Suksesi | Gabime të rëndësishme |
|---|---|---|---|
| `GET /api/auth/csrf` | Pa body | `200`, token CSRF dhe cookie sesioni | `500` |
| `POST /api/auth/login` | `{"username":"...","password":"..."}` | `202`, kërkohet OTP | `401`, `422`, `429`, `503` |
| `POST /api/auth/verify-otp` | `{"otp_code":"123456"}` | `200`, sesioni i stafit | `401`, `422` |
| `POST /api/auth/change-password` | Fjalëkalimi aktual, i ri dhe konfirmimi | `200` | `401`, `422` |
| `POST /api/auth/logout` | Cookie + `X-CSRF-Token` | `200` | `401`, `419` |
| `GET /api/products?q=tea&category=herbal&page=1&page_size=20` | Filtra opsionalë | `200`, produkte dhe faqezim | `422` |
| `GET /api/orders?status=N%C3%AB%20pritje` | Sesion stafi; status opsional | `200`; kurieri sheh vetëm porositë e caktuara | `401`, `403`, `422` |
| `POST /api/orders` | Të dhënat e klientit dhe `items` | `201`; admin/farmacist | `401`, `403`, `404`, `409`, `422` |
| `PATCH /api/orders/{id}` | `{"status":"Në përgatitje"}` ose `{"courier_id":3}` | `200` | `401`, `403`, `404`, `409`, `422` |
| `DELETE /api/orders/{id}` | `{"cancellation_reason":"..."}` | `200`, anulim dhe kthim stoku | `401`, `403`, `404`, `409`, `422` |
| `GET /api/orders/track/{tracking_code}` | Kod publik i gjurmimit | `200` | `404` |
| `POST /api/customers/register` | Emër, email, fjalëkalim dhe pëlqime opsionale | `201` | `409`, `419`, `422`, `503` |
| `POST /api/customers/login` | Email dhe fjalëkalim | `200` | `401`, `419`, `422`, `429`, `503` |
| `POST /api/customers/logout` | Sesion klienti + CSRF | `200` | `401`, `419`, `503` |
| `GET /api/customers/me` | Sesion klienti | `200` | `401`, `503` |
| `GET /api/customers/orders` | Sesion klienti | `200`, vetëm porositë e llogarisë | `401`, `503` |
| `GET/POST /api/customers/favorites` | Sesion klienti; POST merr `product_id` dhe CSRF | `200`/`201` | `401`, `404`, `419`, `422`, `503` |
| `DELETE /api/customers/favorites/{product_id}` | Sesion klienti + CSRF | `200` | `401`, `404`, `419`, `503` |
| `PUT /api/customers/preferences` | Tre vlera boolean për pëlqimet + CSRF | `200` | `401`, `419`, `422`, `503` |

Shkrimet e autentikuara kërkojnë cookie-n e sesionit dhe header-in `X-CSRF-Token`. Body-t përdorin `Content-Type: application/json`. Për të krijuar porosi, roli duhet të jetë `admin` ose `farmacist`; dërgesat e kurierit kufizohen te porositë e caktuara. Shumat financiare në endpoint-et e stafit përfshihen vetëm për `admin`.

### Shembull kërkese për porosi

```http
POST /api/orders
Content-Type: application/json
X-CSRF-Token: <token>
Cookie: herbabloom_session=<sesion>
```

```json
{
  "customer": "Klient Testues",
  "email": "klienti@example.com",
  "phone": "044000000",
  "city": "Prizren",
  "address": "Rruga Testuese",
  "items": [
    {"product_id": 1, "quantity": 2},
    {"product_id": 2, "quantity": 1}
  ]
}
```

Përgjigjja e pritshme pas krijimit është `201 Created` me `success: true`, identifikuesin e porosisë, kodin e gjurmimit dhe statusin fillestar. Përgjigjja përmban shuma vetëm kur përdoruesi është administrator.

### Validimi dhe trajtimi i gabimeve

- Pa sesion në endpoint privat: `401 AUTHENTICATION_REQUIRED`.
- Roli nuk lejohet: `403 FORBIDDEN`.
- Produkti/porosia nuk ekziston: `404 PRODUCT_NOT_FOUND` ose `404 ORDER_NOT_FOUND`.
- Të dhëna të pavlefshme, si `page=0` ose artikull pa sasi: `422 VALIDATION_ERROR`.
- Stoku nuk mjafton ose statusi i porosisë nuk lejon kalimin: `409`.
- Mungon ose është i pavlefshëm token-i CSRF: `419`.

Shembull real i formatit JSON për porosi që nuk ekziston:

```http
HTTP/1.1 404 Not Found
Content-Type: application/json
```

```json
{
  "success": false,
  "error": "ORDER_NOT_FOUND",
  "message": "Order does not exist."
}
```

Shembull për validim të faqëzimit (`GET /api/products?page=0`):

```json
{
  "success": false,
  "error": "VALIDATION_ERROR",
  "message": "page must be positive and page_size must be between 1 and 100."
}
```

## 3. Demonstrimi dhe verifikimi i kryer

Në ambientin lokal Laragon janë verifikuar përmes HTTP:

- Më 4 nëntor 2026: `GET /api/orders` pa sesion → `401`; `GET /api/orders/track/NOTFOUND123` → `404`; `GET /api/products?page=0` → `422`.
- Të njëjtën ditë, ballina, katalogu, shporta, bestseller-at, ofertat, faqja “Rreth nesh” dhe llogaria kthyen HTTP `200`.
- `php -l` kaloi për 103 skedarë PHP në projekt (përfshirë `vendor/`); ky është kontroll sintakse, jo test funksional i të gjitha rrjedhave.
- Kontrolli i qasjes së farmacistit: vlerat financiare mungojnë në porositë API dhe kolonat e totalit nuk shfaqen në porositë aktive/historike.
- Më 5 nëntor 2026 u kontrolluan përsëri 28 skedarë PHP të aplikacionit me `php -l`; kontrolli i MySQL lokal (8.4.3) konfirmoi kolonat `me_ofertat.imazhi` dhe `me_porosite_online.klient_id`. U kontrolluan me HTTP faqet e produkteve, ofertave dhe bestseller-ave (`200`), si dhe gjenerimi i URL-së së ruajtur të imazhit në ballinë. Databaza ekzistuese dhe kolonat e nevojshme për funksionet e shtuara janë në rregull; nuk kërkohet importim apo verifikim në databazë tjetër për këtë dorëzim.

Kërkesat GET të listuara u përsëritën në Laragon dhe nuk krijuan porosi apo llogari. Funksionet e panelit dhe të dyqanit i kam testuar manualisht. Demonstrimi live me profesorin do të bëhet gjatë prezantimit. Udhëzuesi kërkon evidencë konkrete të testimit dhe demonstrim real; pamjet e ekranit nuk janë kërkesë e veçantë dhe nuk e zëvendësojnë demonstrimin. Aplikacioni aktualisht ekzekutohet lokalisht; për instalim të riprodhueshëm ndiqen udhëzimet e README-së.

## 4. Çështje teknike dhe mënyra e zgjidhjes

- **Stoku në lote:** sasitë nuk ruhen si një numër i vetëm në produkt; llogariten nga batch-et e vlefshme. Rezervimi ndjek skadencën më të afërt dhe përdor transaksione për të shmangur shitjen mbi stokun.
- **Anulimi:** rikthimi bëhet te batch-et ku ishte zbritur stoku, jo si shtim i përgjithshëm i pasaktë; në rast gabimi transaksioni anulohet.
- **API dhe faqet përdorin të njëjtën logjikë:** ruteri REST përdor funksionet e përbashkëta të autentikimit/auditimit dhe të inventarit, duke shmangur një gjendje tjetër të stokut.
- **Krahasimi i skemës:** DDL-ja aktuale është shtuar te `database/schema.sql`; databaza ekzistuese u kontrollua dhe përmban kolonat e nevojshme për veçoritë e shtuara. Udhëzimet për importim të ri në README janë vetëm për instalime të ardhshme, jo punë e mbetur për këtë dorëzim. Llogaria fillestare e administratorit dhe cilësimet e dyqanit konfigurohen veçmas, pa fjalëkalime të shpërndara në GitHub.

## 5. Përgatitja për prezantim

1. Hape databazën dhe trego tabelat, çelësat dhe lidhjet e diagramit.
2. Hape `db.php` dhe shpjego PDO, parametrizimin dhe variablat e mjedisit.
3. Në klient API, kërko produktet dhe trego përgjigjen `200`.
4. Kërko porosi pa sesion dhe trego `401`; kërko gjurmim të panjohur dhe trego `404`; dërgo `page=0` dhe trego `422`.
5. Me llogari testuese, demonstro OTP dhe rrjedhën e porosisë pa ndryshuar të dhëna reale.

Skema dhe disa faza të projektit janë versionuara në GitHub, por historia nuk dokumenton çdo fazë të implementimit. Importimi i skemës dhe demonstrimi i rrjedhave reale duhet të verifikohen veçmas sipas udhëzuesit të kursit.

## Shtesë për migrimin e kalendarit

Migrimi 007_delivery_calendar.sql krijon me_kalendar_dite, me_kalendar_porosi dhe me_kalendar_lock. Tabelat lidhin ditët e kurierit me porositë, ruajnë arsyet e ndryshimit të datës dhe koordinojnë caktimet paralele. Krijimi përdor CREATE TABLE IF NOT EXISTS dhe INSERT IGNORE.

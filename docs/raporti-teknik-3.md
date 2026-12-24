# Raporti Teknik 3 – Frontend-i, integrimi dhe progresi funksional

**Projekti:** HerbaBloom – Sistemi për menaxhimin e barnatores bimore
**Studentja:** Vesa Kastrati

## 1. Organizimi i frontend-it

Projekti përdor PHP të renderuar në server dhe jo një aplikacion SPA. Kjo është arkitektura ekuivalente për organizimin e kërkuar: faqet trajtojnë pamjen dhe veprimet, funksionet e përbashkëta ripërdorin komponentët dhe `api/index.php` trajton kërkesat JSON.

```text
herbabloom/
├── admin/
│   ├── ofertat.php      Konfigurimi i seteve dhe ngarkimi i imazheve të ofertave
│   ├── cilesimet.php    Cilësimet dhe Visual Design Studio për administratorin
│   ├── perdoruesit.php  Llogaritë e stafit dhe pamja e integruar e hyrjeve/sesioneve
│   ├── _session_management.php  Përmbledhja dhe historiku i sesioneve/tentativave
│   ├── sesionet.php     Ridrejtim i URL-së së vjetër te seksioni i përdoruesve
│   ├── notifications.php  Njoftimet administrative të stafit
│   ├── _visual_design_studio.php  Kontrollet dhe parapamja e studios së dizajnit
│   └── visual-design-studio.js    Përditësimi i parapamjes dhe formularit
├── web/
│   ├── _functions.php   Header/footer, karta produktesh, CSRF, sesion, shportë
│   ├── _design.php      Konfigurimi, validimi dhe CSS-ja e dizajnit të publikuar
│   ├── index.php        Ballina, galeria e imazheve, kategori dhe bestseller
│   ├── produktet.php    Katalogu, filtrat dhe sugjerimet e kërkimit
│   ├── shporta.php      Gjendja e shportës dhe sasitë
│   ├── checkout.php     Validimi dhe krijimi transaksional i porosisë
│   ├── gjurmo.php       Statusi dhe historiku me kod gjurmimi
│   ├── llogaria.php     Hyrja, regjistrimi, porositë, favorites, pëlqimet
│   ├── bestseller.php   Renditje nga shitjet reale të dorëzuara
│   ├── oferta.php       Setet që janë konfiguruar në databazë
│   ├── rreth-nesh.php   Histori orientuese dhe shënim për pretendimet
│   ├── style.css        Dizajni responsive dhe gjendjet e komponentëve
│   └── store.js         Kontrollet e karuselit, ndërrimi automatik i videove dhe kërkimi live
└── web-images/          Imazhet dhe videot lokale të storefront-it
```

Ballina (`web/index.php`) ka katër slide me videot `hero-slide-1.mp4`–`hero-slide-4.mp4`. Videoja aktive kalon te slide-i pasues kur mbaron; shigjetat dhe pikat lejojnë ndërrim manual. Poshtë videos hero paraqitet galeria e imazheve `ballina*.jpg` si karta në shirit horizontal, të renditura sipas numrit dhe të lëvizshme me shigjeta majtas/djathtas ose scroll me prekje. Skedarët e mediave ruhen lokalisht në `web-images/` dhe përjashtohen nga Git, prandaj duhet të jenë të pranishëm në instalimin ku hapet dyqani.

Në katalogun `web/produktet.php`, produktet renditen sipas datës së shtimit dhe marrin etiketën “E re” për 30 ditët e para, kur janë aktive dhe të dukshme në web.

`web/_functions.php` shërben si shtresa e përbashkët e paraqitjes dhe logjikës së sesionit. Gjendja e shportës së vizitorit ruhet në sesion, ndërsa katalogu, çmimet dhe stoku lexohen nga MySQL. API-ja përdor të njëjtat rregulla për identitetin e klientit dhe të njëjtën logjikë të stokut që përdorin porositë.

Në sidebar, lidhja “Përdoruesit” hap menaxhimin e llogarive dhe seksionin e sesioneve/hyrjeve në të njëjtën faqe. Administratori sheh hyrjet e fundit dhe tentativat e stafit/klientëve, si dhe mund të mbyllë sesionet e tjera. Njoftimet administrative kanë faqen e tyre `admin/notifications.php`; qasja kontrollohet sipas rolit.

## 2. Rrjedha kryesore: kërkimi dhe porosia online

```text
Kërkimi në katalog
  -> JavaScript pret shkrimin dhe dërgon GET /api/products?q=...
  -> API kërkon në databazë me PDO dhe kthen sugjerimet JSON
  -> frontend-i i paraqet si tekst të koduar me lidhje te produkti

Kërkimi nga ikona e header-it
  -> hap dialogun e kërkimit pa larguar përdoruesin nga faqja
  -> kërkon produkte përmes API-së dhe përputh kategori/faqe lokale
  -> lidhja e zgjedhur hap produktin, kategorinë ose faqen përkatëse

Shtimi në shportë
  -> Formular POST me token CSRF
  -> web/shporta.php verifikon produktin aktiv, sasinë dhe stokun aktual
  -> ID-ja/sasia ruhen në sesion, jo çmimi i dërguar nga shfletuesi
  -> përdoruesi kthehet te faqja ku po shfletonte; numri i shportës përditësohet

Konfirmimi i porosisë
  -> web/checkout.php validon të dhënat e dërgesës në server
  -> transaksioni rilexon produktet, ofertat dhe tarifën nga databaza
  -> rezervohet stoku nga batch-et e vlefshme dhe regjistrohen lëvizjet
  -> ruhet porosia, artikujt dhe statusi fillestar
  -> COMMIT; shporta pastrohet dhe klienti dërgohet te gjurmimi
  -> gabimi para COMMIT bën ROLLBACK dhe formulari shfaq mesazh gabimi
```

Çmimi dhe stoku verifikohen në backend, edhe nëse ndryshojnë pasi faqja e shportës është hapur. Rezervimi bazohet në lotet me stok të vlefshëm; stoku i skaduar nuk shitet. Faqja e gjurmimit përdor token-in e porosisë dhe paraqet historikun e statuseve.

## 3. Llogaritë, të preferuarat dhe ofertat

Klientët ruhen në `me_klientet`, veçmas nga `me_perdoruesit` e stafit. Fjalëkalimet ruhen me `password_hash`; hyrja ka kufizim tentativash, sesion të veçantë dhe logout me token CSRF. Porositë e llogarisë filtrohen me `klient_id`. Të preferuarat dhe pëlqimet për njoftime lidhen me klientin, dhe asnjë pëlqim nuk regjistrohet nëse kutitë nuk zgjidhen.

Setet përdorin produkte reale të katalogut dhe çmimin e vendosur nga administratori. Faqja publike nuk sajon zbritje: çmimi i mëparshëm shfaqet vetëm kur totali aktual i përbërësve tejkalon çmimin e konfiguruar të setit. Bestseller-at llogariten nga lëvizjet `shitje` të porosive me status `Dorëzuar`, kështu që përfshihen edhe komponentët e seteve.

Skema për këto funksione gjendet te `database/schema.sql`; për instalimet ekzistuese, migrimi 001 krijon llogaritë/ofertat dhe lidhjen opsionale të porosive, migrimi 002 shton kolonën e imazhit të ofertës nëse mungon, ndërsa migrimi 003 krijon tabelën e Visual Design Studio. Gjashtë setet fillestare përgatiten veçmas te `database/seeds/001_herbabloom_bundles.sql` dhe `database/seeds/002_herbabloom_bundles.sql`, pas krijimit të tabelave dhe importimit të katalogut real. Seed-et aplikohen në databazën lokale vetëm pasi kontrollohen produktet dhe stoku ekzistues.

### Imazhet dhe videot

Skedarët lokalë mbahen te `web-images/`; slug-et e produkteve/ofertave përdoren për hartëzimin e parazgjedhur të imazheve lokale. Paneli lejon zgjedhjen e fotografive nga kompjuteri për produktet dhe setet/ofertat; formatet JPG, PNG, WebP dhe AVIF pranohen deri në 8 MB, kontrollohen nga serveri dhe ruhen me emër unik. Rrugët relative ruhen në databazë, ndërsa `product_image_path()` dhe `offer_image_path()` i kthejnë në adresa të vlefshme për instalimin aktiv. Visual Design Studio përdor të njëjtin zgjedhës për sfondin, imazhin e Hero dhe posterin; mund të përdorë edhe asetet ekzistuese lokale. Mungesa e një imazhi të vlefshëm shfaq placeholder. Ngarkimet nën `web-images/` përjashtohen nga Git dhe duhen kopjuar veçmas gjatë deployment-it. Manifesti i skedarëve është te `IMAGE_ASSETS.md`.

### Visual Design Studio

Administratori konfiguron ngjyrat, tipografinë dhe sfondet e dyqanit te cilësimet. Imazhet për sfondin, Hero dhe posterin zgjidhen nga kompjuteri ose nga asetet lokale ekzistuese; zgjedhja e skedarit përditëson edhe parapamjen live. Ndryshimet ruhen si draft veçmas nga dizajni i publikuar; parapamja live mund të shfaqë ballinën, katalogun ose detajet e një produkti në përmasa desktop, tablet dhe telefon. Publikimi kërkon konfirmim të veçantë. Konfigurimi publikohet në `me_web_design`; për instalimet ekzistuese kërkohet migrimi `database/migrations/003_visual_design_studio.sql`. Parapamja e draftit lejohet vetëm për administratorin e kyçur.

## 4. API-ja dhe trajtimi i gjendjeve

API-ja kthen JSON të njëtrajtshëm me `success`, `data` ose `error`/`message`. Kërkesat që ndryshojnë të dhëna përdorin cookie sesioni dhe `X-CSRF-Token`.

| Metoda | Endpoint | Input-i kryesor | Output-i/statuset kryesore |
|---|---|---|---|
| `GET` | `/api/auth/csrf` | Pa body | `200`: `{"success":true,"csrf_token":"..."}` dhe cookie sesioni |
| `POST` | `/api/customers/register` | `name`, `email`, `password`; opsionale `new_products`, `discounts`, `offers` (boolean) | `201`: ID/emër/email; `409` email ekzistues, `419` CSRF, `422` input, `503` migrimi |
| `POST` | `/api/customers/login` | `email`, `password` | `200`: ID/emër/email; `401` kredenciale, `419` CSRF, `422` input, `429` limit, `503` migrimi |
| `POST` | `/api/customers/logout` | Pa body; sesion + CSRF | `200`: mesazh daljeje; `401` sesion, `419` CSRF, `503` migrimi |
| `GET` | `/api/customers/me` | Sesioni i klientit | `200`: profil dhe pëlqimet; `401` pa sesion, `503` migrimi |
| `GET` | `/api/customers/orders` | Sesioni i klientit | `200`: listë e porosive të veta dhe kodeve të gjurmimit; `401`, `503` |
| `GET` | `/api/customers/favorites` | Sesioni i klientit | `200`: listë e produkteve të preferuara; `401`, `503` |
| `POST` | `/api/customers/favorites` | `product_id`; sesion + CSRF | `201`: produkti u ruajt; `401`, `404` produkti, `419`, `422`, `503` |
| `DELETE` | `/api/customers/favorites/{product_id}` | ID në URL; sesion + CSRF | `200`: produkti u largua; `401`, `404` favorite, `419`, `503` |
| `PUT` | `/api/customers/preferences` | `new_products`, `discounts`, `offers` (boolean); sesion + CSRF | `200`: preferencat u ruajtën; `401`, `419`, `422`, `503` |

Shembull regjistrimi (të gjitha fushat e pëlqimit janë opsionale dhe mungesa e tyre ruan `false`):

```http
POST /api/customers/register
Content-Type: application/json
X-CSRF-Token: <token>
Cookie: herbabloom_session=<sesion>
```

```json
{
  "name": "Klient Testues",
  "email": "klienti@example.com",
  "password": "fjalekalim-i-gjate",
  "new_products": false,
  "discounts": true,
  "offers": false
}
```

Përgjigjja `201 Created` përmban `{"success":true,"data":{"id":1,"name":"Klient Testues","email":"klienti@example.com"}}`. Token-i merret fillimisht me `GET /api/auth/csrf`; përdoret i njëjti cookie sesioni dhe header CSRF për veprimet që ndryshojnë të dhëna.

Gjendjet e ndërfaqes:

- **Duke u kërkuar / duke u përpunuar:** status i dukshëm për kërkimin live dhe dërgimin e formularëve; parandalon dërgimin e dyfishtë.
- **Bosh:** shportë bosh, pa porosi, pa të preferuara ose pa oferta shfaqin udhëzim dhe lidhje për veprimin vijues.
- **Gabim:** validimi i formularit, artikulli pa stok, kodi i gjurmimit që mungon dhe përgjigjet e dështuara të kërkimit japin mesazh të kuptueshëm.
- **API:** pa hyrje kthehet `401`; input i pavlefshëm `422`; porosi që mungon `404`; funksionet e klientit pa migrim `503`.

Shembuj të verifikuar lokalisht:

```json
HTTP 422
{"success":false,"error":"VALIDATION_ERROR","message":"page must be positive and page_size must be between 1 and 100."}
```

```json
HTTP 404
{"success":false,"error":"ORDER_NOT_FOUND","message":"Order does not exist."}
```

## 5. Verifikimi dhe kufijtë aktualë

Në mjedisin Laragon u kryen kontrolle pa krijuar porosi ose llogari klientësh:

- Më 4 nëntor 2026, `php -l` kaloi për 103 skedarë PHP në projekt (përfshirë `vendor/`), dhe `git diff --check` nuk raportoi gabime hapësirash. Ky kontroll nuk zëvendëson testet funksionale.
- Ballina, katalogu, shporta, ofertat, bestseller-at, rreth nesh dhe llogaria kthyen HTTP 200.
- API-ja ktheu 401 për listën e porosive pa sesion, 404 për kod gjurmimi të panjohur dhe 422 për parametrin e pavlefshëm `page=0`.
- Migrimet u aplikuan në databazën lokale `herbabloom_db`; dy seed-et përgatitën gjashtë sete bazë, me përbërje prej 2, 3, 5, 2, 3 dhe 4 produktesh. Asnjë produkt apo porosi ekzistuese nuk u ndryshua nga migrimet.
- Faqet publike të ofertave lexojnë setet nga MySQL. Skedarët përkatës ndodhen në `web-images/`; për disa produkte/oferta përdoret URL-ja e caktuar nga paneli.
- Kontrolli i ballinës në viewport 659 px nuk gjeti imazhe të prishura ose dalje horizontale. Kur mungon skedari, shfaqet placeholder lokal.
- Databaza e lexuar gjatë kontrollit më 5 nëntor 2026 përmbante 102 produkte, katër kategori aktive dhe shtatë oferta aktive; një ofertë kishte URL imazhi të ruajtur. Këto janë të dhëna të momentit, jo numër i fiksuar në kod; katalogu merret nga databaza.

Porosia reale nuk u dërgua gjatë kontrollit vetëm-lexim, për të mos krijuar të dhëna gjatë verifikimit teknik. Për provat ose demonstrimin e ardhshëm, nëse paraqiten rrjedha që krijojnë porosi/llogari, përdoren llogari dhe të dhëna testuese. Databaza ekzistuese është kontrolluar dhe nuk kërkohet krijimi i një databaze tjetër.

Për prezantimin mund të tregohet kodi i kërkimit në `web/store.js`, query i përgatitur te `api/index.php`, kontrolli në `web/checkout.php` dhe rezervimi i batch-eve te `admin/_inventory.php`.

## 6. Përfunduar dhe hapat deri në beta

**Përfunduar në këtë fazë:** ridizajni responsive, kategori nga databaza, kërkim AJAX në API, shportë me çmime/stok të rillogaritur në server, checkout transaksional, gjurmim, bestseller nga shitjet reale, API dhe UI për klientët, favorites/pëlqimet, administrim bazë i seteve dhe INTELLIGENCE CENTER për administratorin.

INTELLIGENCE CENTER shfaqet si një hyrje në sidebar; faqja `admin/intelligence.php` lidh gjashtë modulet: Smart Pharmacy Intelligence (shitjet e dorëzuara, mesatarja 30-ditore, ditët e pritshme të stokut, rimbushja dhe lotet që skadojnë); FEFO Smart Picking (parapamje e ndarjes dhe përjashtim i loteve të skaduara/recall në rezervimin real); Pharmacy Digital Twin (skenarë të ruajtur për përdoruesin pa ndryshuar shitjet ose stokun); Product Recall & Batch Traceability (bllokim/lirim, shitje neto dhe lëvizjet sipas batch-it); Supplier Intelligence (regjistrim dhe pranim transaksional, metrika vetëm nga furnizimet e regjistruara); Pharmacy Activity Replay (timeline, filtra dhe snapshot-e të kufizuara për të mos ruajtur sekrete apo të dhëna kontakti).

Tabelat dhe migrimi shtesë përshkruhen në [Raportin Teknik 2](raporti-teknik-2.md) dhe formulat/procedurat në [Udhëzuesin e Intelligence Center](intelligence-center.md). Më 24 nëntor 2026, 37 skedarët PHP të aplikacionit kaluan `php -l`, JavaScript-i kaloi `npm run check:js`, faqet e reja u renderuan vetëm-lexim me sesion prove dhe aktiviteti testues i auditimit u kthye mbrapsht brenda transaksionit. Nuk u dërguan formularë që do të ndryshonin të dhëna reale gjatë këtij kontrolli teknik. Veçmas nga ky kontroll vetëm-lexim, testimin manual funksional të panelit dhe dyqanit e kam kryer vetë; demonstrimi live me profesorin mbetet i planifikuar.

Funksionet ekzistuese në panel dhe në web i kam testuar manualisht. Demonstrimi live me profesorin është planifikuar për prezantimin dhe ende nuk është bërë.

**Punë e mbetur për prezantimin/dorëzimin:** zhvillo demonstrimin live me profesorin gjatë prezantimit dhe konfirmo tekstet e pretendimet për biznesin. Udhëzuesi kërkon demonstrim praktik dhe evidencë konkrete të testimit; pamjet e ekranit nuk janë kërkesë e veçantë dhe nuk e zëvendësojnë demonstrimin. Asetet vizuale janë për përdorim lokal; për publikimin e tyre në GitHub duhen përdorur vetëm skedarë që ke të drejtë t'i shpërndash. Aplikacioni ekzekutohet lokalisht dhe udhëzimet e README-së përshkruajnë këtë mënyrë; nëse deployment-i publik nuk është i mundur, udhëzuesi kërkon ekzekutim të riprodhueshëm.

Raportet 1–4 dhe ndryshimet e ridizajnit janë të pranishme në repository. Udhëzuesi kërkon evidencë testimi, kontrolle sigurie/konfigurimi dhe demonstrim praktik. Funksionet në panel dhe web i kam testuar manualisht; demonstrimi live me profesorin do të zhvillohet në prezantim. Raporti Teknik 4 përmbledh rastet dhe rezultatet e testimit; regjistri hap pas hapi i disa testeve manuale mbetet për t'u plotësuar. Aplikacioni aktualisht ekzekutohet lokalisht; nëse deployment-i publik nuk është i mundur, udhëzuesi kërkon udhëzime të qarta e të riprodhueshme për ekzekutim.

## Shtesë për implementimin e kalendarit

Faqja admin/kalendari.php është e arritshme për adminin, farmacistin dhe kurierin nga paneli dhe nga Porositë aktive. admin/_delivery_calendar.php planifikon porositë e krijuara online, manualisht dhe përmes API-së. Grupet automatike nisin nga pesë porosi për qytet; kapaciteti është dhjetë porosi për kurier në ditë. Grupet më të vogla caktohen manualisht.

Kurieri sheh vetëm kalendarin e vet dhe mund ta zhvendosë një dërgesë të ardhshme një herë në një ditë të lirë. Arsyeja ruhet dhe i shfaqet adminit e farmacistit. Dita e re kyçet.

## Shtesë për navigimin dhe animacionet

Header-i i panelit përfshin butonin Shko në web për të gjitha rolet. Filtrimi i njoftimeve të kurierit përfshin vetëm njoftimet e porosive, ndërsa admini dhe farmacisti ruajnë njoftimet ekzistuese. Numrat në Dashboard, Raporte dhe të gjitha faqet e Intelligence Center paraqiten pa animacion numerik.

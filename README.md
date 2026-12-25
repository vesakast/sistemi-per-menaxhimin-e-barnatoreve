# HerbaBloom

HerbaBloom është aplikacion PHP për administrimin e një barnatoreje bimore dhe shitjen online. Projekti përfshin panelin e stafit, dyqanin publik dhe një API REST në JSON. Aplikacioni përdor skemën MySQL me prefiksin `me_`; PHP komunikon me MySQL përmes PDO.

> `database/schema.sql` përmban skemën bazë; përdor `php scripts/migrate.php` për migrimet e Intelligence Center, njoftimeve, kalendarit dhe përmirësimet e këtij kontrolli. Skema nuk përmban rreshta porosish, produktesh, llogarish, fjalëkalimesh apo kredencialesh. Seed-et e seteve krijojnë oferta vetëm kur produktet përbërëse ekzistojnë në katalog.

## Animacionet e borës dhe numrave

Bora shfaqet në dyqan dhe në të gjitha faqet e panelit të adminit, përfshirë navigimin. Ajo grumbullohet mbi skajet e drejta të kartelave dhe ndjek kartelat gjatë scroll-it. Me kursorin mund të formohet një top që kapet dhe hidhet. Topi që kalon kufirin horizontal bie deri në fund të faqes dhe zhduket.

Te **Cilësimet → Personalizimi i dizajnit → Bora**, përdor **Shto borën** ose **Hiq borën**. Parapamja tregon ndryshimin menjëherë. Ruajtja e draftit e mban zgjedhjen për më vonë dhe publikimi e zbaton në dyqan dhe panel. Animacioni respekton preferencën për lëvizje të reduktuara.

Numrat nuk animojnë në Dashboard, Raporte ose në nënfaqet e Intelligence Center. Kartelat statistikore në faqet e tjera të adminit vazhdojnë të animojnë. Kontrollo JavaScript me npm run check:js, testet e numrave me npm run test:motion dhe cilësimin e borës me php scripts/test-snow-design.php.

Header-i i panelit ka butonin Shko në web për adminin, farmacistin dhe kurierin. Kurieri merr vetëm njoftimet e porosive; njoftimet e adminit dhe farmacistit mbeten si më parë.

## Kalendari i dërgesave

Ekzekuto migrimin [007_delivery_calendar.sql](database/migrations/007_delivery_calendar.sql) një herë në databazën ekzistuese. Kalendari është i disponueshëm për adminin, farmacistin dhe kurierin. Planifikimi automatik grupon porositë sipas qytetit kur ka së paku pesë dhe kufizon çdo kurier në dhjetë porosi në ditë. Grupet më të vogla mund të planifikohen manualisht. Kurieri mund ta zhvendosë një ditë të ardhshme një herë, duke zgjedhur një datë të lirë dhe duke shënuar arsyen. Admini dhe farmacisti e shohin arsyen, ndërsa data e re kyçet.

## Raportet teknike

- [Raporti Teknik 1 – Analiza, kërkesat dhe dizajni teknik](docs/raporti-teknik-1.md)
- [Raporti Teknik 2 – Databaza, backend-i dhe API](docs/raporti-teknik-2.md)
- [Raporti Teknik 3 – Frontend-i, integrimi dhe progresi funksional](docs/raporti-teknik-3.md)
- [Raporti Teknik 4 – Testimi, siguria, deployment dhe versioni final](docs/raporti-teknik-4.md)

Këto dokumente përmbledhin projektin dhe mund të shërbejnë si bazë për prezantimet. Funksionet e panelit dhe të dyqanit i kam testuar manualisht. Demonstrimi live me profesorin është planifikuar të bëhet gjatë prezantimit; ende nuk është zhvilluar. Raporti Teknik 4 përmbledh rastet dhe rezultatet e testimit; udhëzuesi kërkon evidencë konkrete dhe demonstrim praktik, jo domosdoshmërisht pamje ekrani. Projekti paraqitet në GitHub si detyrë dhe ekzekutohet lokalisht sipas udhëzimeve të README-së; nëse deployment-i publik nuk është i mundur, udhëzuesi kërkon mënyrë të riprodhueshme ekzekutimi.

## Funksionalitetet kryesore

- Menaxhimi i produkteve dhe stokut sipas loteve dhe datës së skadencës.
- Porosi online dhe manuale, me artikuj të shumtë, caktim të kurierit dhe gjurmim të porosisë.
- Kalendari i dërgesave grupon porositë sipas qytetit, lejon deri në 10 porosi për kurier në ditë dhe regjistron arsyen e ndryshimit të datës.
- Role të stafit: administrator, farmacist dhe kurier.
- Kyçje e stafit me fjalëkalim dhe verifikim OTP me email.
- Menaxhimi i mesazheve të klientëve, cilësimeve të dyqanit dhe raporteve financiare sipas lejeve.
- Menaxhimi i stafit me pamje të integruar për sesionet, hyrjet e fundit dhe njoftimet administrative.
- Dyqan responsive me ridizajn të storefront-it, kategori, kërkim live, bestseller-a, shportë, oferta dhe gjurmim porosie.
- Visual Design Studio në panelin e administratorit: ruajtje drafti, publikim të veçantë, parapamje live dhe menaxhim të teksteve/fotove/videove në ballinë dhe te “Rreth nesh”.
- INTELLIGENCE CENTER vetëm për administratorin: analiza të stokut/shitjeve, FEFO në backend, Digital Twin, recall të loteve, regjistrim furnitorësh/furnizimesh dhe timeline aktivitetesh.
- Llogari të ndara për klientët, të preferuarat, preferencat me pëlqim dhe sete/oferta të konfiguruara përmes migrimit opsional.
- Administrimi i imazheve të produkteve, seteve/ofertave dhe Visual Design Studio përmes zgjedhjes së skedarëve; imazhet/video lokale ruhen në `web-images/`.
- API REST për autentikim, produkte, porosi, gjurmim dhe llogari klientësh.

## Arkitektura dhe lidhja PHP–databazë

```text
Shfletuesi (web/ ose admin/) ── formularë/HTTP ──┐
Klienti i API-së ─────────────── JSON/HTTP ─────┤
                                                v
                         PHP (validim, role, logjikë biznesi)
                                                |
                                    PDO + SQL të përgatitura
                                                |
                                                v
                              MySQL: databaza herbabloom_db
```

`db.php` krijon lidhjen PDO dhe e ruan objektin e lidhjes te `$pdo`. Faqet e `admin/`, faqet e `web/` dhe `api/index.php` përdorin të njëjtën lidhje. Për shembull, API-ja merr listën e produkteve nga `me_produktet` dhe pamja `me_produktet_stoku`; gjatë krijimit të porosisë, PHP lexon produktet, shkruan porosinë dhe artikujt e saj, rezervon sasinë nga `me_stoku_batch` dhe regjistron lëvizjet në `me_stoku_levizjet`. Llogaritë e klientëve dhe setet ruhen në tabelat e veçanta `me_klientet`, `me_klient_favorites`, `me_klient_preferencat`, `me_ofertat` dhe `me_oferta_items`. Këto ndryshime bëhen brenda transaksioneve.

Pra, **PHP nuk e krijon vetë databazën dhe API-ja nuk është tabelë databaze**. MySQL ruan të dhënat; PHP i lexon ose i ndryshon ato dhe API-ja kthen përgjigje JSON. Projekti nuk krijon apo migron tabela gjatë kërkesave.

## Teknologjitë

- PHP 8.1 ose më i ri (i verifikuar me PHP 8.3), me PDO MySQL dhe OpenSSL
- MySQL 8
- HTML, CSS dhe JavaScript
- Node.js dhe npm për kontrollimin sintaksor të JavaScript-it gjatë zhvillimit (nuk kërkohen për ekzekutimin e dyqanit)
- Laragon për zhvillim lokal
- PHPMailer për dërgimin e kodeve OTP

PHP/PDO përshtatet me ambientin Laragon dhe lejon përdorimin e query-ve të përgatitura; MySQL ruan të dhënat relacionale; HTML/CSS/JavaScript implementojnë ndërfaqen pa framework të rëndë.

Për të kontrolluar sintaksën e skedarëve JavaScript pas ndryshimeve, ekzekuto `npm run check:js` nga dosja kryesore e projektit. Ky kontroll përdor Node.js pa instaluar paketa shtesë; Node.js nuk zëvendëson PHP-në dhe nuk kërkohet për ta hapur aplikacionin.

## Struktura e projektit

```text
herbabloom/
├── admin/       Paneli i stafit, RBAC, inventari, porositë dhe Intelligence Center
├── api/         Rutimi i API-së REST dhe konfigurimi Apache
├── database/    Skema SQL, migrimet për databazat ekzistuese dhe seed-et
├── docs/        Raportet teknike dhe udhëzuesit e moduleve
├── public/      JavaScript për dialogët e përbashkët të dyqanit
├── scripts/     Vegla CLI për konfigurimin fillestar
├── web/         Dyqani publik dhe rrjedhat e klientit
├── web-images/  Imazhet dhe videot e përdorura nga dyqani
├── IMAGE_ASSETS.md  Manifesti dhe prejardhja e aseteve vizuale
├── db.php       Lidhja PDO, sesioni dhe ndihmësit e sigurisë
├── session_tracking.php  Regjistrimi dhe ndjekja e sesioneve
├── package.json Skriptet npm për kontrollimin e JavaScript-it
├── composer.json
└── composer.lock
```

## Ekzekutimi lokal me Laragon

1. Klono repository-n në dosjen e web-it të Laragon-it dhe ndiz Apache/MySQL.
2. Krijo databazën `herbabloom_db` dhe importo `database/schema.sql` përmes HeidiSQL ose klientit MySQL. Skema krijon tabelat dhe pamjen; nuk fshin objekte ekzistuese dhe nuk fut porosi, produkte ose klientë. **Përdor databazë të re/bosh; mos importo mbi databazë me të dhëna që dëshiron t’i ruash.**
   Për instalim automatik në databazë pa tabela përdor `php scripts/setup.php`; komanda refuzon databazë që ka tabela dhe ekzekuton migrimet pas skemës bazë.
3. Importo ose krijo produktet reale në katalog, pastaj ekzekuto sipas radhës `database/seeds/001_herbabloom_bundles.sql` dhe `database/seeds/002_herbabloom_bundles.sql`. Skriptet krijojnë gjithsej gjashtë sete nga slugs ekzistues dhe llogarisin çmimet si shuma e çmimeve aktuale të përbërësve; nuk sajojnë ulje.
4. Për databazë ekzistuese, krijo backup. Pas importimit të `schema.sql` në databazë të re, vendos `DB_*` dhe ekzekuto `php scripts/migrate.php`. Komanda regjistron versionet e aplikuara në `me_schema_migrations` dhe ndalet nëse migrimi 008 duket pjesërisht i aplikuar. Në databazat me migrime 001–003 të kryera, runner-i zbaton 004–008. Për strukturë të pjesshme, ndalu dhe krahaso skemën para se të vazhdosh. Mos importo `schema.sql` mbi databazë aktive.
5. Ekzekuto `composer install` për varësitë PHP. Për shkarkimin e paketave PHP CLI duhet të ketë aktivizuar extension-in `zip` ose të ketë `unzip`/7-Zip të disponueshëm. Në Laragon kontrollo `php -m`; nëse mungon `zip`, aktivizo `extension=zip` në `php.ini` të PHP CLI-së dhe rihap terminalin.
6. Konfiguro variablat e mjedisit për procesin PHP:

   - `DB_HOST` (parazgjedhja lokale: `127.0.0.1`)
   - `DB_NAME` (parazgjedhja: `herbabloom_db`)
   - `DB_USER` dhe `DB_PASSWORD`
   - `SMTP_HOST`, `SMTP_PORT`, `SMTP_USER`, `SMTP_PASSWORD`, `SMTP_FROM`

   Verifikimi i email-it dhe rikuperimi i fjalëkalimit dërgojnë linke njëpërdorimëshe që skadojnë pas 30 minutash. Pa SMTP funksional klienti nuk mund ta verifikojë email-in.

7. Pasi ta krijosh administratorin fillestar sipas udhëzimeve më poshtë, hape dyqanin te `/web/index.php`, panelin te `/admin/login.php` ose API-në te `/api/`.

Për një instalim të ri pa llogari stafi, krijo administratorin fillestar nga terminali me `php .\scripts\create_initial_admin.php`. Komanda refuzon të vazhdojë nëse ekziston qoftë edhe një llogari stafi, cakton email-in e dhënë si destinacion OTP dhe kërkon ndryshimin e fjalëkalimit në hyrjen e parë. Para ekzekutimit, vendos përkohësisht fjalëkalimin në variablën `HERBABLOOM_INITIAL_ADMIN_PASSWORD`; në PowerShell mund ta marrësh pa e shfaqur në ekran kështu:

```powershell
$securePassword = Read-Host "Fjalëkalimi fillestar" -AsSecureString
$env:HERBABLOOM_INITIAL_ADMIN_PASSWORD = [System.Net.NetworkCredential]::new("", $securePassword).Password
try {
    php .\scripts\create_initial_admin.php
} finally {
    Remove-Item Env:\HERBABLOOM_INITIAL_ADMIN_PASSWORD
    $securePassword.Dispose()
}
```

Vendosi paraprakisht `DB_*` që komanda të lidhet me databazën e re/bosh, jo me databazë që përmban llogari ekzistuese. Për hyrje reale duhet gjithashtu të konfigurohen `SMTP_*`; pa to, kodi OTP nuk mund të dërgohet.

Në Laragon, adresat tipike janë `http://herbabloom.test/web/`, `http://herbabloom.test/admin/login.php` dhe `http://herbabloom.test/api/products`. Mund të përdoret edhe `http://localhost/herbabloom/...`, në varësi të konfigurimit lokal.

Pas importimit, konfigurimi tjetër i dyqanit në `me_cilesimet` mund të plotësohet nga paneli. Skema që dorëzohet nuk krijon llogari fillestare apo fjalëkalim. OTP-ja kërkon `otp_email` të konfiguruar dhe SMTP funksional.

`db.php` ka vlera parazgjedhëse për zhvillim lokal (`root` pa fjalëkalim). Në server ose në GitHub mos vendos kredenciale në kod: cakto variablat e mjedisit dhe përdor përdorues MySQL me privilegje minimale. Mos publiko `SMTP_PASSWORD`, fjalëkalime, kode OTP, të dhëna klientësh ose kopje të databazës.

Për demonstrim mund të mbushësh vetëm një katalog bosh: në PowerShell vendos `$env:HB_SEED_DEMO='YES'` dhe ekzekuto `php scripts/seed_demo.php`. Seed-i shton tri produkte sintetike dhe ilustrimin origjinal `assets/demo-herb.svg`; nuk krijon porosi ose llogari dhe refuzon katalog që ka produkte.

## Kontrollet e porosive, stokut dhe llogarive

- Oferta e setit çaktivizohet e gjitha kur çaktivizohet ose hiqet nga web-i një përbërës. Shporta dhe checkout mbledhin kërkesat e stokut për artikuj individualë dhe të gjitha setet para se të lejojnë vazhdimin; rezervimi ruan kontrollin transaksional FEFO.
- Recall-i gjurmon lëvizjet sipas batch-it, bllokon kalimin e porosisë në rrugë/dorëzim dhe regjistron njoftimin me email për porositë e dorëzuara. Kur SMTP dështon ose porosia nuk ka email, paneli shënon rastin për kontakt manual.
- Farmacisti konfirmon listën e loteve FEFO para statusit “Në përgatitje”. Korrigjimi i stokut ruan ndryshimin me arsyen dhe përdoruesin në `me_stoku_levizjet`.
- Gjurmimi publik kufizohet në 10 kërkime për IP në minutë në web dhe API. Nuk kthen kontaktin, arsyet e brendshme të anulimit ose shënimet e stafit.
- Llogaritë e klientëve kërkojnë email të verifikuar. Linket e verifikimit dhe rikuperimit janë të hash-uara, njëpërdorimëshe dhe skadojnë pas 30 minutash.
- `admin/kategorite.php` menaxhon kategoritë. Furnizimet mbështesin ndryshim drafti, pranim real të pjesshëm/të plotë dhe anulim të pjesës së mbetur.
- Porosia ka gjendje pagese të ndarë nga dërgesa. Paneli regjistron pagesa/rimbursime dhe nxjerr faturë të printueshme; mund të zgjidhet “Ruaj si PDF” nga dritarja e printimit.
- Raportet mbështesin periudhë, CSV, kosto batch-i dhe fitim bruto të llogaritshëm. Porositë e vjetra pa kosto batch-i shfaqen veçmas si njësi pa kosto historike.
- Produktet, shitjet dhe historiku kanë kërkim/filtrim/paginim. Krijimi i porosive, llogaritja e shumës së artikujve dhe kalimi i statuseve kalojnë në funksione të përbashkëta.

Për kontrollet lokale: `npm run test:business` teston rregullat e stokut, shumën, lejet e statuseve, pagesat, OTP-në dhe fushat publike të gjurmimit. `npm run test:stock`, `npm run test:review` dhe `npm run test:api-auth` kërkojnë `DB_NAME` të një databaze të veçantë që mbaron me `_test`; testet bëjnë rollback dhe refuzojnë databazë tjetër. `test:review` mbulon linket njëpërdorimëshe, rikthimin e stokut në anulim, korrigjimet e stokut, faturën, lotet, recall-in, pagesën cash dhe pranimin e pjesshëm/të plotë të furnizimit. `test:api-auth` provon endpoint-et me sesione sintetike për admin, farmacist dhe kurier.

## INTELLIGENCE CENTER

Përdorimi, formulat, kufizimet dhe procedura e migrimit janë përshkruar te [Udhëzuesi i Intelligence Center](docs/intelligence-center.md). Modulet përdorin vetëm të dhënat ekzistuese dhe të regjistruara; nuk pretendojnë AI. Furnitorët/furnizimet historike nuk mund të nxirren nga struktura e mëparshme, prandaj paneli fillon pa histori furnizimesh dhe metrikat shfaqin mungesën e të dhënave.

## API REST

Kërkesat me body përdorin `Content-Type: application/json`. Shkrimet e autentikuara përdorin cookie-n e sesionit dhe header-in `X-CSRF-Token`. Hyrja e stafit ka dy hapa: `POST /auth/login` nis dërgimin e OTP-së dhe `POST /auth/verify-otp` e verifikon atë.

| Metoda | Endpoint | Përmbledhja | Përgjigjet kryesore |
|---|---|---|---|
| GET | `/auth/csrf` | Merr token CSRF dhe cookie sesioni | `200` |
| POST | `/auth/login` | Username/fjalëkalim; nis hyrjen me OTP | `202`, `401`, `422`, `429`, `503` |
| POST | `/auth/verify-otp` | Verifikon kodin OTP | `200`, `401`, `422` |
| POST | `/auth/change-password` | Ndryshon fjalëkalimin e llogarisë | `200`, `401`, `422` |
| POST | `/auth/logout` | Mbyll sesionin | `200`, `401`, `419` |
| GET | `/products?q=tea&page=1&page_size=20` | Kërkon produktet publike | `200`, `422` |
| GET | `/orders?status=N%C3%AB%20pritje` | Liston porositë e stafit; kurieri sheh të caktuarat | `200`, `401`, `403`, `422` |
| POST | `/orders` | Krijon porosi me artikuj; administrator/farmacist | `201`, `401`, `403`, `404`, `409`, `422` |
| PATCH | `/orders/{id}` | Ndryshon statusin ose cakton kurier | `200`, `401`, `403`, `404`, `409`, `422` |
| DELETE | `/orders/{id}` | Anulon porosinë dhe rikthen stokun | `200`, `401`, `403`, `404`, `409`, `422` |
| GET | `/orders/track/{tracking_code}` | Gjurmim publik me kod | `200`, `404` |
| POST | `/customers/register` | Regjistron klient dhe pëlqimet opsionale për njoftime | `201`, `409`, `419`, `422`, `503` |
| POST | `/customers/login` | Hyrje e klientit me kufizim tentativash | `200`, `401`, `419`, `422`, `429`, `503` |
| POST | `/customers/logout` | Mbyll sesionin e klientit | `200`, `401`, `419`, `503` |
| GET | `/customers/me` | Profili dhe preferencat e klientit të kyçur | `200`, `401`, `503` |
| GET | `/customers/orders` | Porositë e llogarisë së klientit | `200`, `401`, `503` |
| GET/POST | `/customers/favorites` | Liston ose ruan produkte të preferuara | `200`/`201`, `401`, `404`, `419`, `422`, `503` |
| DELETE | `/customers/favorites/{product_id}` | Largon një të preferuar të klientit | `200`, `401`, `404`, `419`, `503` |
| PUT | `/customers/preferences` | Përditëson pëlqimet për njoftime | `200`, `401`, `419`, `422`, `503` |

Për shembujt e hyrjes, trupave JSON, përgjigjeve dhe gabimeve shih [Raportin Teknik 2](docs/raporti-teknik-2.md).

## Fotografitë lokale

Imazhet e parazgjedhura ruhen lokalisht në `web-images/` dhe disa emra skedarësh lidhen me slugu e produktit/ofertës. Ballina përdor katër video lokale `hero-slide-1.mp4` deri `hero-slide-4.mp4`; poshtë hero shfaq edhe galerinë horizontale të fotove/videove të zgjedhura në Visual Design Studio. Aty administratori mund të ngarkojë, heqë ose zëvendësojë mediat për ballinën dhe faqen “Rreth nesh”, si dhe të ndryshojë tekstet përkatëse; ndryshimet bëhen publike vetëm pasi të publikohen. Imazhet pranohen si JPG, PNG, WebP ose AVIF deri në 8 MB, videot si MP4 ose WebM deri në 50 MB (serveri mund të vendosë kufi më të ulët). Skedarët kontrollohen, marrin emër unik dhe ruhen te `web-images/`. Në Visual Design Studio mund të zgjidhen edhe imazhe lokale ekzistuese. Asetet lokale nuk versionohen në Git, prandaj duhen kopjuar veçmas në instalimin e faqes.

Skedarët e mediave të instalimit lokal gjenden te `web-images/` dhe përjashtohen nga GitHub; dosja përmban vetëm `.gitkeep` në repository. Ngarkimet e reja nuk përfshihen në Git dhe duhen kopjuar veçmas në serverin e instalimit. Manifesti dhe gjendja lokale e skedarëve janë te [IMAGE_ASSETS.md](IMAGE_ASSETS.md). Për përdorimin e tyre në një instalim tjetër, shto vetëm skedarë që ke të drejtë t'i shpërndash.

## Siguria dhe shënime për dorëzim

### Hyrjet dhe sesionet e përdoruesve

Pamja e sesioneve dhe hyrjeve është integruar te `admin/perdoruesit.php`, nën menaxhimin e llogarive; nuk ka më lidhje të veçantë në sidebar. URL-ja e vjetër `admin/sesionet.php` ridrejton te ky seksion. Shfaqen sesionet e stafit dhe klientëve, hyrjet e fundit dhe tentativat e dështuara. Sesioni shënohet aktiv kur ka aktivitet brenda 5 minutave; skadon pas 30 minutash pa kërkesë. Administratori mund ta revokojë një sesion dhe përdoruesi del në kërkesën e ardhshme.

Për databazat ekzistuese, ekzekuto në HeidiSQL migrimin [006_user_sessions.sql](database/migrations/006_user_sessions.sql) një herë, brenda databazës `herbabloom_db`. Skema e plotë për instalime të reja e përfshin po ashtu tabelën `me_user_sessions`. Ruhet vetëm SHA-256 i ID-së së sesionit, bashkë me IP-në dhe agjentin e shfletuesit; cookie ose ID e papërpunuar e sesionit nuk ruhen. Hyrjet e mëparshme që s'kanë rresht sesioni regjistrohen kur përdoruesi hap faqen tjetër pas përditësimit.

- Query-t e databazës përdorin PDO dhe parametrizim; daljet HTML kodohen për mbrojtje nga XSS.
- Paneli kontrollon rolin në backend; veprimet e shkrimit mbrohen me CSRF. API-ja përdor të njëjtat rregulla për sesionin/rolet dhe kërkon CSRF për shkrimet e autentikuara.
- Fjalëkalimet hash-ohen; hyrja e stafit kërkon OTP. Të ardhurat dhe shumat në pamjet e stafit/API-në e stafit shfaqen vetëm për administratorin; gjurmimi publik kthen përmbledhjen e porosisë për klientin.
- `composer.lock` versionohet, ndërsa `vendor/` përjashtohet nga Git; instalo varësitë me `composer install`.
- `database/schema.sql` përmban strukturën bazë të tabelave `me_` dhe pamjen e stokut, por jo tabelat e Intelligence Center dhe njoftimeve administrative që krijohen nga migrimet 004–005. Skema nuk përmban porosi, katalog privat, llogari, fjalëkalime apo kredenciale. Setet fillestare krijohen veçmas me skriptet e seed-it pas importimit të katalogut.
- Commit-et në GitHub nuk duhen paraqitur si regjistrim i plotë i çdo faze të zhvillimit. Dokumentet e publikuara përshkruajnë veçoritë sipas implementimit aktual; demonstrimi praktik mbetet i domosdoshëm.

## Verifikimi i pikave të profesorit · 24 dhjetor 2026

Migrimi `008_professor_review.sql` u aplikua në databazën lokale `herbabloom_db` përmes HeidiSQL; query pasuese konfirmoi pesë tabelat dhe pesë kolonat e reja. Për testin e integrimit u krijua databazë e përkohshme bosh `herbabloom_review_test`, u importua `database/schema.sql`, u ekzekutuan migrimet 004–008 dhe testi përfundoi me sukses. Databaza provuese u hoq pas testit; databaza reale nuk u përdor për shkrime testi.

Kontrollet e kryera:

- `php -l` kaloi për 60 skedarë PHP të projektit.
- `npm run test:business` kaloi 22 pohime për stokun e kombinuar, shumën, autorizimin e statuseve, pagesat, OTP-në dhe fshehjen e të dhënave private në gjurmimin publik.
- `npm run test:stock` kaloi rezervimin/rikthimin e stokut dhe bllokimin e ofertës me produkt joaktiv në databazë të izoluar.
- `npm run test:review` kaloi 38 pohime integrimi në databazë të izoluar për tokenët e klientit, anulimin/rikthimin e stokut, korrigjimin e stokut, faturën, lotet, recall-in, pagesën cash dhe furnizimin e pjesshëm/të plotë.
- `npm run test:api-auth` kaloi 10 kërkesa API me sesione sintetike: admin/farmacist shohin porositë sipas rolit, kurieri vetëm porositë e caktuara, fushat financiare janë të kufizuara dhe shkrimet refuzojnë rolet e palejuara.
- Roli i panjohur refuzohet nga rregulli i përbashkët i kalimit të statusit; testi i rregullave tani ka 22 pohime.
- `npm run test:motion`, `npm run check:js` dhe `git diff --check` kaluan; u shfaqën vetëm paralajmërime për LF/CRLF.
- Në Postman, API-ja lokale ktheu `200` për `/products`, `422` për `page=0` dhe `401` për `/orders` pa autentikim.
- U dërgua një email provues përmes variablave ekzistuese `SMTP_*`; kredencialet nuk ruhen në repository dhe nuk shfaqen në log.

Statusi i pagesës përditësohet si “Papaguar”, “Pjesërisht paguar” ose “Paguar” sipas shumës neto; rimbursimi i plotë shënohet “Rimbursuar”.

Eksporti PDF i raporteve kryhet me “Printo / Ruaj si PDF” të shfletuesit. Fitimi bruto është i llogaritshëm vetëm kur kostoja historike e lotit është regjistruar; raporti veçon njësitë pa kosto dhe nuk shpik vlera për porositë e vjetra. Kontrolli vetëm-lexim në databazën lokale gjeti 9/9 rreshta furnizimi me kosto loti, por vetëm 4 nga 54 rreshta shitjeje të dorëzuara lidhen me këto kosto; 50 rreshta shitjeje mbeten pa kosto historike të rikuperueshme. Testet Postman të shënuara këtu mbulojnë vetëm endpoint-et e listuara, jo çdo rrjedhë të autentikuar të panelit.
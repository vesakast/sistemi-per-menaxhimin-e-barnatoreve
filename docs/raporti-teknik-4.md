# Raporti Teknik 4 – Testimi, siguria, deployment dhe versioni final

**Projekti:** HerbaBloom – Sistemi për menaxhimin e barnatores bimore
**Studentja:** Vesa Kastrati
**Gjendja e këtij raporti (6 dhjetor 2026):** testimin manual të funksioneve të panelit dhe të dyqanit e kam kryer vetë. Demonstrimi live me profesorin nuk është bërë ende dhe mbetet i planifikuar për prezantim; ai është i ndarë nga testimi që kam kryer unë. Udhëzuesi kërkon evidencë konkrete të testimit dhe demonstrim praktik; nuk kërkon posaçërisht pamje ekrani dhe thekson se ato nuk e zëvendësojnë demonstrimin real.

Ky raport ndjek kërkesat për Raportin Teknik 4 në udhëzuesin e lëndës: testim me evidencë, siguri/konfigurim, version pothuajse final ose udhëzime të riprodhueshme ekzekutimi dhe punët e mbetura. Kontrollet T01–T07 u kryen në Laragon më 4 nëntor 2026; kontrollet T11–T12 më 5 nëntor 2026; kontrollet teknike T14–T17 më 5 dhjetor 2026; T10 dhe T18–T19 më 6 dhjetor 2026. T08 dhe T13 shënojnë testimin manual të kryer nga autorja; data e saktë e këtyre provave nuk është regjistruar veçmas. Asnjëra nuk paraqitet si demonstrim apo vlerësim nga profesori.

## 1. Qasja dhe rezultatet e testimit

Testimin manual funksional të panelit të stafit dhe të dyqanit e kam kryer vetë; skenarët manualë që i kam testuar kanë funksionuar siç pritej. Për raportin janë shënuar edhe skenarët konkretë HTTP, kontrolli i sintaksës dhe rezultatet e kontrolleve të konfigurimit. Rrjedhat që krijojnë porosi/llogari ose dërgojnë email nuk u përsëritën gjatë kontrolleve teknike vetëm-lexim, për të mos ndryshuar databazën ekzistuese. T08 dhe T13 pasqyrojnë testimin tim manual dhe rezultatet e konfirmuara prej meje; demonstrimi me profesorin mbetet i ndarë.

| ID | Skenari dhe prova | Rezultati i pritur | Statusi |
|---|---|---|---|
| T01 | `php -l` për skedarët PHP të aplikacionit dhe varësitë e instaluara lokalisht në `vendor/`: 103 skedarë | Pa gabime sintakse | PASS |
| T02 | Hapja e ballinës, katalogut, shportës, bestseller-ave, ofertave, faqes “Rreth nesh” dhe llogarisë në Laragon | HTTP 200 | PASS |
| T03 | `GET /api/products?page=0` | HTTP 422 për parametrin e pavlefshëm | PASS |
| T04 | `GET /api/orders` pa sesion autentik | HTTP 401 | PASS |
| T05 | `GET /api/orders/track/NOTFOUND123` | HTTP 404 për kod gjurmimi që nuk ekziston | PASS |
| T06 | `git diff --check` për ndryshimet lokale | Pa gabime hapësirash | PASS |
| T07 | Skanim statik i skedarëve tekst të versionuar dhe të papërfshirë ende në Git për header-a çelësash privatë dhe vlera të dukshme të konfigurimit DB/SMTP/API | Të mos gjenden sekrete të ngulitura | PASS, me kufizime |
| T08 | Testim manual funksional i panelit të stafit dhe dyqanit, i kryer nga autorja | Veprimet e testuara në panel dhe dyqan kryhen me rezultatet e pritshme | PASS — testet manuale që kreva dolën siç pritej; demonstrimi live me profesorin mbetet veçmas te T09 |
| T09 | Demonstrim live i aplikacionit me profesorin gjatë prezantimit (i ndarë nga T08) | Aplikacioni dhe rrjedhat e zgjedhura funksionojnë gjatë demonstrimit | Planifikuar; ende nuk është zhvilluar |
| T10 | `composer install` nga `composer.json`/`composer.lock` në dosje të përkohshme të pastër, me PHP Zip të aktivizuar për procesin (6 dhjetor 2026) | Varësitë instalohen sipas lockfile-it | PASS — PHPMailer 7.1.1 u instalua; pa Zip instalimi ndaloi me gabimin për mungesë të Zip/unzip/7-Zip |
| T11 | Rishikim lokal më 5 nëntor 2026: `php -l` për 28 skedarët PHP të aplikacionit (pa `vendor/`); MySQL 8.4.3; kolonat e imazhit të ofertës dhe lidhjes së porosisë me klientin | Sintaksë e vlefshme dhe kolonat e pritshme | PASS |
| T12 | Kërkesa HTTP për katalogun, ofertat dhe bestseller-at; verifikim i URL-së së ruajtur të imazhit në HTML të ballinës | Faqet përgjigjen dhe URL-ja e imazhit renderohet | PASS; kontroll lokal, pa krijuar të dhëna |
| T13 | Testim manual nga autorja: menaxhimi i sesioneve brenda “Përdoruesit”, njoftimet administrative dhe kalimi automatik i katër videove të ballinës | Sesionet dhe njoftimet menaxhohen siç pritet; karuseli kalon automatikisht nëpër katër videot | PASS — të gjitha rrjedhat e testuara dolën siç pritej; demonstrimi me profesorin mbetet T09 |
| T14 | `php -l` për 43 skedarët PHP të aplikacionit, pa `vendor/` (5 dhjetor 2026) | Pa gabime sintakse | PASS |
| T15 | `npm run check:js` (5 dhjetor 2026) | Skedarët JavaScript kalojnë kontrollin e sintaksës | PASS |
| T16 | Krahasim vetëm-lexim i `database/schema.sql` dhe migrimeve me databazën: 31 tabela të deklaruara, kolonat e tyre dhe pamja `me_produktet_stoku` | Tabelat/kolonat e deklaruara ekzistojnë; pamja e stokut përjashton recall-et aktive | PASS — të gjitha përputhen; u identifikuan edhe 11 tabela të vjetra jashtë skemës aktuale |
| T17 | Kërkesa HTTP vetëm-lexim: ballina, `GET /api/products?page=0`, `GET /api/orders` pa sesion | Përkatësisht HTTP 200, 422 dhe 401 | PASS |
| T18 | Në Chrome: shfaqja e 17 fotove të galerisë në rend numerik, pa etiketa të dukshme; lëvizja djathtas/majtas me butona dhe paraqitja në viewport 390 px | Fotot paraqiten si shirit horizontal pa tituj mbi to; butonat lëvizin shiritin dhe kartat përshtaten për telefon | PASS — kontroll vizual dhe ndërveprues më 6 dhjetor 2026 |
| T19 | Instalimi i `schema.sql` dhe migrimeve 004/005 në databazë prove të veçantë; 12 produkte sintetike me lote, dy seed-et e seteve, Composer lockfile dhe bootstrap-i i administratorit | Skema, varësitë, katalogu dhe llogaria fillestare verifikohen pa prekur `herbabloom_db` | PJESËRISHT — 31 tabela, pamja e stokut, 12 produkte, 12 lote dhe 6 sete me 19 artikuj; faqet kthyen 200, API-ja ktheu 12 produkte dhe `page=0` 422; CLI bootstrap krijoi administratorin dhe hash-i i fjalëkalimit u verifikua. Dërgimi i OTP-së nuk u testua, sepse SMTP nuk ishte konfiguruar |
| T20 | Test HTTP multipart i `admin_store_uploaded_image()` me PNG të vlefshëm, tekst jo-imazh, skedar mbi 8 MB dhe kërkesë pa skedar | Imazhi i vlefshëm ruhet me rrugë relative unike; skedari i pavlefshëm dhe ai mbi kufi refuzohen; mungesa e skedarit mbetet opsionale | PASS — PNG u ruajt dhe u pastrua pas kontrollit; dy rastet e pavlefshme kthyen HTTP 422; kërkesa pa skedar ktheu `null`; testet nuk ndryshuan databazën |

Statusi PASS i T08 dhe T13 bazohet në testimin manual të kryer nga autorja dhe konfirmimin e saj se rrjedhat e testuara dolën siç pritej; nuk është vlerësim paraprak nga profesori. T10 është instalim i varësive nga lockfile në dosje prove; kërkoi aktivizimin e Zip për PHP CLI. T14–T17 janë kontrolle teknike lokale të përsëritura më 5 dhjetor; testet e databazës dhe HTTP ishin vetëm-lexim. T18 është kontroll vizual/ndërveprues i ballinës në shfletues. Në T19 skema/migrimet u importuan në databazë të izoluar, Composer u instalua nga lockfile në kopje prove të burimit dhe u testuan katalogu, seed-et dhe krijimi i administratorit me CLI; hash-i i fjalëkalimit u verifikua, por dërgimi OTP me SMTP nuk u testua. T20 testoi rrugën e ngarkimit drejtpërdrejt me kërkesa multipart reale; fotografia provuese u fshi pas verifikimit. Krahasimi T16 mbuloi emrat e tabelave/kolonave dhe kontrollin e recall-it në view, jo tipe, indekse dhe constraint-e një për një. U gjetën 11 tabela të vjetra pa prefix `me_`, të cilat nuk deklarohen nga skema/migrimet aktuale dhe nuk u gjetën si referenca SQL në kodin PHP; nuk u ndryshuan. T09 nuk ka ndodhur ende. Pamjet e ekranit nuk janë kërkesë e veçantë; udhëzuesi kërkon evidencë konkrete dhe demonstrim praktik. Kontrollet HTTP nuk përbëjnë testim të plotë të rrjedhave të porosisë. Projekti nuk ka suite të automatizuar testesh të konfiguruar në `composer.json`.

### Gabimi i gjetur dhe korrigjimi

Kontrolli statik zbuloi përdorimin e `PDOException::getCode()` për të dalluar gabimet SQL me SQLSTATE `23000`. Kodi u ndryshua të lexojë SQLSTATE nga `errorInfo[0]` në [api/index.php](../api/index.php), [web/llogaria.php](../web/llogaria.php) dhe [admin/ofertat.php](../admin/ofertat.php). Sintaksa pas ndryshimit kaloi për të 103 skedarët PHP. Korrigjimi është verifikuar me lint; rasti real i dublikatës nuk është pjesë e provave HTTP/DB që përsërita.

## 2. Kontrollet bazë të sigurisë dhe konfigurimit

- Fjalëkalimet e stafit dhe klientëve ruhen/verifikohen me `password_hash()` dhe `password_verify()`; nuk u gjetën fjalëkalime apo çelësa privatë të ngulitur në skedarët tekst të skanuar.
- Lidhja PDO përdor prepared statements jo-emuluese; validimi kryhet në PHP, rolet kontrollohen në backend, ndërsa veprimet e shkrimit përdorin CSRF.
- Sesioni konfigurohet me `HttpOnly`, `SameSite=Lax` dhe strict mode; gabimet e PHP nuk shfaqen te përdoruesi.
- `DB_*` dhe `SMTP_*` lexohen nga variablat e mjedisit. Vlerat lokale parazgjedhje të `db.php` nuk duhen përdorur në server; vendos përdorues DB me privilegje minimale dhe kredenciale jashtë repository-t.
- Skanimi i sekreteve ishte statik dhe me modele tekstuale; ai nuk është provë e plotë se asnjë sekret nuk ekziston, sidomos në skedarë binarë, histori Git apo kopje jashtë projektit.
- Imazhet dhe videot e instalimit lokal mbahen te `web-images/` dhe përjashtohen nga GitHub; në repository mbahet vetëm dosja bosh.
- `composer.lock` versionohet, por `vendor/` përjashtohet nga Git sipas `.gitignore`; varësitë instalohen lokalisht me `composer install`.
- Pamja e hyrjeve/sesioneve ndodhet tani te `admin/perdoruesit.php`; `admin/sesionet.php` ridrejton te seksioni i ri. `schema.sql` përfshin `me_user_sessions`, ndërsa migrimi 005 krijon veçmas tabelat e njoftimeve administrative dhe 004 krijon tabelat e Intelligence Center. Funksionet në panel u testuan manualisht nga autorja (T13); migrimet dhe databaza përshkruhen veçmas te Raporti Teknik 2.

Ky është kontroll bazë i konfigurimit dhe kodit të zgjedhur, jo audit i plotë sigurie ose test penetrimi.

## 3. Ekzekutimi lokal, deployment-i dhe demonstrimi i planifikuar

Versioni aktual është ndërtim lokal në Laragon dhe nuk është publikuar në internet; nuk është konfiguruar host publik ose domain për projektin. Në këtë raport, deployment publik nënkupton një aplikacion të hostuar dhe të arritshëm përmes internetit; GitHub dhe `localhost` nuk janë hosting publik. Meqë projekti ekzekutohet lokalisht, README-ja jep hapat e riprodhueshëm për Laragon dhe kjo është mënyra e planifikuar për demonstrim. Udhëzuesi rekomandon URL publike kur është e mundur, por pranon mënyrë të riprodhueshme lokale kur hosting-u publik nuk është në dispozicion. Demonstrimi live me profesorin mbetet i hapur; testet manuale janë përfunduar nga autorja dhe rezultatet janë përmbledhur në T08 dhe T13.

README-ja jep hapat lokalë me PHP 8.1+, MySQL 8, Composer, skemën/migrimet, katalogun, seed-et dhe variablat `DB_*`/`SMTP_*`; për instalim të ri dokumenton edhe bootstrap-in CLI të administratorit. Më 6 dhjetor 2026 skema dhe migrimet 004/005 u importuan në databazën prove; u krijuan 31 tabela, pamja e stokut, 12 produkte, 12 lote, 6 sete me 19 artikuj dhe një administrator sintetik me fjalëkalim të hash-uar. Ballina, katalogu dhe hyrja kthyen 200; API-ja ktheu 12 produkte dhe `page=0` ktheu 422. Composer u instalua nga lockfile në kopje prove me `zip` aktivizuar për procesin. `herbabloom_db` nuk u prek. Dërgimi real i OTP-së nuk u testua sepse databaza prove nuk kishte konfigurim SMTP.

**Punët e mbetura para prezantimit final:**

- Kryej demonstrimin live me profesorin gjatë prezantimit.

## Shtesë e verifikimit të kalendarit, 24 dhjetor 2026

Sintaksa PHP e skedarëve të prekur kaloi kontrollin php -l dhe git diff --check nuk raportoi gabime. Migrimi 007_delivery_calendar.sql u ekzekutua në HeidiSQL te herbabloom_db; pesë query përfunduan me zero paralajmërime. Nuk u krye testim vizual ose testim nga fillimi në fund i planifikimit, kapacitetit dhe ndryshimit të datës.

## Shtesë e verifikimit të header-it dhe animacioneve

Kontrolli sintaksor PHP mbuloi admin/_functions.php, admin/shitjet.php, admin/kalendari.php, admin/_delivery_calendar.php, api/index.php dhe web/checkout.php. Testim vizual i butonit në header, filtrimit të njoftimeve ose çaktivizimit të animacioneve nuk është kryer.

## Shtesë: përgjigjja ndaj pikave të profesorit, 24 dhjetor 2026

U shtuan kufizimi i ofertave me përbërës joaktivë, agregimi i stokut të shportës, bllokimi i dërgesave që lidhen me lote të tërhequra, regjistrimi i njoftimeve të klientëve të prekur, konfirmimi i loteve fizike, korrigjimet e stokut, rate limit i gjurmimit, verifikimi/rikuperimi i llogarive, CRUD kategorish, furnizime me pranim të pjesshëm, pagesa/fatura, raporte CSV/periudhe/kosto, paginim dhe funksione të përbashkëta për porosi/status. Migrimi i ri është [008_professor_review.sql](../database/migrations/008_professor_review.sql); konfigurimi i ri dokumentohet në README.

Verifikimi i përditësuar më 24 dhjetor 2026: `php -l` kaloi për 60 skedarë PHP; `npm run test:business` kaloi 22 pohime për pagesat, OTP-në, rolet dhe privatësinë e gjurmimit; `npm run test:review` kaloi 38 pohime integrimi për linket njëpërdorimëshe, faturën, lotet, recall-in, pagesat, anulimin, korrigjimin e stokut dhe furnizimet pjesërisht/të plota; `npm run test:api-auth` kaloi 10 kërkesa API me sesione sintetike për admin, farmacist dhe kurier; `npm run test:motion`, `npm run check:js` dhe `git diff --check` kaluan (vetëm paralajmërime LF/CRLF). `npm run test:stock` kaloi në një databazë të veçantë të krijuar nga skema e pastër dhe migrimet 004–008; databaza provuese u hoq pas testit. Në Postman, endpoint-i lokal `/products` ktheu 200, `page=0` ktheu 422 dhe `/orders` pa sesion ktheu 401. U dërgua një email SMTP provues duke përdorur variablat e mjedisit; kredencialet nuk u shfaqën dhe nuk u shtuan në repository. Migrimi 008 u aplikua në `herbabloom_db` përmes HeidiSQL dhe struktura u verifikua me query leximi. U korrigjua edhe klasifikimi i pagesës së pjesshme dhe u mbulua me katër pohime të reja.

Kufizimet e raportimit mbeten të qarta: eksporti PDF përdor printimin/ruajtjen PDF të shfletuesit. Fitimi bruto për porositë e vjetra pa kosto batch-i të regjistruar nuk mund të rindërtohet; pamja raporton njësitë pa kosto dhe fitimin e llogaritshëm. Postman verifikoi endpoint-et publike dhe refuzimin pa sesion; `test:api-auth` thirri drejtpërdrejt endpoint-et me sesione sintetike dhe provoi scope-in e kurierit, autorizimin e farmacistit/adminit, ndalimin e kurierit për shkrim dhe fshehjen e shumave. OTP-ja dhe tokenët e klientit kanë teste automatike të logjikës/databazës; dërgimi SMTP u pranua, por marrja dhe përdorimi i kodit real të email-it nuk u provua në klientin e email-it.
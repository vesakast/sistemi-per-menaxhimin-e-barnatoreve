# HerbaBloom Intelligence Center

## Përmbledhje

INTELLIGENCE CENTER është pjesë e panelit ekzistues të administratorit. Faqet kontrollohen nga RBAC i `admin/auth_check.php`; vetëm roli `admin` mund t'i hapë. Logjika përdor PDO, query të përgatitura, CSRF dhe ndihmësit ekzistues të daljes HTML.

Databaza para migrimit nuk kishte furnitorë, dërgesa furnizimi apo recalls. Nuk ka mënyrë të besueshme për të rindërtuar historikun e vjetër të furnizimeve nga porositë e shitjes ose lëvizjet e stokut. Për këtë arsye tabelat e reja nisin bosh dhe metrikat e furnitorëve tregojnë “Të dhëna të pamjaftueshme” derisa të regjistrohen pranime reale.

## Modulet dhe llogaritjet

### Smart Pharmacy Intelligence

- Shitjet e njësive dhe të ardhurat llogariten vetëm nga porositë me status `Dorëzuar`, duke përdorur `data_dorezimit` dhe `me_porosi_items`.
- Grafiku grupon shitjet sipas ditës në një dritare 7, 30 ose 90-ditore.
- Produktet më të shitura dhe me shitje të ulëta krahasohen me njësitë e dorëzuara në 90 ditët e fundit.
- Mesatarja ditore është `njësi të dorëzuara në 30 ditë / 30`. Ditët e pritshme të stokut janë `stok i disponueshëm / mesatare ditore`; nuk paraqitet kur nuk ka shitje historike.
- Pragu i rimbushjes është `mesatarja ditore × 30 + stoku minimal`. Sasia e sugjeruar është diferenca pozitive nga stoku aktual. Kjo është rregull statistikor i thjeshtë, jo AI.
- Lote me sasi pozitive brenda 60 ditëve nga skadenca listohen veçmas; lotet me recall aktiv përjashtohen.

### FEFO Smart Picking

Faqja parapamjen ndarjen e sasisë sipas datës më të afërt të skadencës. Lotet pa datë vijnë pas loteve me datë; lotet e skaduara dhe me recall aktiv nuk përzgjidhen. Ekrani nuk ndryshon stokun. Rezervimi real në web, API dhe porositë manuale përdor `admin/_inventory.php::reserve_stock()` brenda transaksioneve të thirrësve, regjistron zbritjen për çdo batch dhe dështon nëse sasia nuk mjafton.

### Pharmacy Digital Twin

Një skenar llogarit efektin e ndryshimit të kërkesës, vonesës së furnitorit, kostos së fundit të regjistruar dhe humbjes së simuluar nga skadenca. Rezultatet përdorin shitjet e dorëzuara në 30 ditët e fundit dhe stokun e disponueshëm. Skenarët ruhen te `me_simulation_scenarios`, të lidhur me përdoruesin krijues. Hapja, ruajtja ose fshirja e një skenari nuk ndryshon stokun, çmimet, porositë ose shitjet. Nëse nuk ka çmim furnizimi të regjistruar, vlera monetare e ndryshimit nuk llogaritet.

### Product Recall & Batch Traceability

Administratori mund të aktivizojë ose lirojë një recall me arsye. Çdo veprim ruhet veçmas, bashkë me përdoruesin dhe kohën. Një indeks unik me kolonë të gjeneruar lejon vetëm një recall aktiv për batch, ndërsa historia e mëparshme mbetet. Pamja `me_produktet_stoku` dhe rezervimi FEFO përjashtojnë batch-et e bllokuara. Faqja tregon stokun aktual, shitjet neto nga lëvizjet e tipit `shitje` dhe `anullim`, si dhe historikun e lëvizjeve për batch.

### Supplier Intelligence

Administratori regjistron furnitorin, draftin me 1–30 artikuj (produkt, batch, sasi, kosto njësi, skadencë) dhe datën e pritshme. Drafti nuk prek stokun. Pranimi përdor transaksion, krijon ose rrit batch-in, shkruan `me_stoku_levizjet` me tipin `shtim` dhe lidh rreshtin e furnizimit me batch-in. Nëse batch-i ekzistues ka datë tjetër skadence ose recall aktiv, pranimi ndalet.

- Vlera e furnizimeve është shuma e `sasi × kosto njësie` për furnizimet e pranuara.
- Koha mesatare është koha nga krijimi i draftit deri në pranim dhe shfaqet pasi të ketë pranime.
- Përqindja në kohë llogaritet vetëm për furnizime me datë të pritshme: pranim jo më vonë se afati.
- Krahasimi i çmimit paraqet koston e fundit dhe atë pararendëse për të njëjtin produkt/furnitor. Nuk krahasohen ose hamendësohen çmime të paregjistruara.

### Pharmacy Activity Replay

`audit_log()` vazhdon të ruajë hyrjet në `me_audit_log` dhe paralelisht shton metadata të sigurta te `me_activity_replay`. Aktivitetet e vjetra që nuk kanë kopje të re shfaqen si hyrje `legacy`; ndërfaqja mbështet filtra përdoruesi, moduli, teksti i veprimit dhe intervali kohor dhe kufizon listën në 500 hyrje.

Snapshot-et para/pas filtrojnë çelësa që përmbajnë fjalëkalim, OTP, token, secret, hash, CSRF, kredencial, email, telefon ose adresë. Shkrimet ekzistuese të porosive, produkteve dhe stokut japin metadata për objektin; përditësimet e produkteve/statusit kanë edhe snapshot-e të kufizuara. Historiku ekzistues nuk mbushet prapa me vlera para/pas që nuk janë ruajtur.

## Migrimi i databazës

1. Bëj dump të plotë të databazës dhe ruaje larg repository-t publik.
2. Kontrollo me `information_schema` që tabelat `me_batch_recalls`, `me_simulation_scenarios`, `me_suppliers`, `me_supply_orders`, `me_supply_order_items` dhe `me_activity_replay` nuk ekzistojnë ose kanë skemë të miratuar.
3. Kontrollo që `me_stoku_batch`, `me_perdoruesit`, `me_produktet`, dhe pamja `me_produktet_stoku` kanë kolonat e pritshme. Mos importo `database/schema.sql` në databazën ekzistuese.
4. Ekzekuto `database/migrations/004_intelligence_center.sql` një herë. `CREATE TABLE IF NOT EXISTS` nuk riparon tabela me strukturë të ndryshme; nëse gjenden emra ekzistues, ndalo dhe krahaso strukturën.
5. Kontrollo tabelat, foreign keys dhe pamjen. Krahaso sasitë e `me_stoku_batch` me dump-in para migrimit. Migrimi ndryshon vetëm skemën/pamjen, nuk krijon hyrje biznesi.

Migrimi zëvendëson vetëm pamjen e stokut që ajo të përjashtojë recall-et aktive. Si çdo DDL në MySQL, veprimet mund të kryhen me autocommit; dump-i para migrimit është mënyra e rikthimit. Migrimi nuk përdor `DROP`, `TRUNCATE` ose fshirje të rreshtave ekzistues.

## Kontrolli dhe testimi

- Kontrollo sintaksën e të gjithë PHP-ve të aplikacionit me `php -l` dhe JavaScript-in me `npm run check:js`.
- Në një databazë testuese, provo ndarjen FEFO me dy batch-e, batch të skaduar, recall aktiv dhe sasi që tejkalon batch-in e parë.
- Provo recall/release dhe konfirmo që batch-i rikthehet në stok vetëm pas lirimit dhe nëse nuk ka skaduar.
- Provo krijimin/pranimin e një furnizimi testues dhe verifiko transaksionin, batch-in, lëvizjen dhe metrikat; mos përdor furnizime prove në të dhënat reale.
- Provo skenarë Digital Twin dhe verifiko që vlerat reale të stokut, porosive dhe çmimeve nuk ndryshojnë.
- Testo filtrat e Activity Replay, mungesën e të dhënave dhe qasjen për rolet jo-admin.
- Kontrollo pamjen responsive në desktop/telefon. Kontrollet statike nuk zëvendësojnë rrjedhat e testimit në databazë të veçuar.

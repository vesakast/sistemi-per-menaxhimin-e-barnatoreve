# Raporti Teknik 1 – Analiza, kërkesat dhe dizajni teknik

**Projekti:** HerbaBloom – Sistemi për menaxhimin e barnatores bimore
**Studentja:** Vesa Kastrati
**Repository:** [vesakast/sistemi-per-menaxhimin-e-barnatoreve](https://github.com/vesakast/sistemi-per-menaxhimin-e-barnatoreve)

> Ky dokument përmbledh dizajnin dhe funksionet e projektit aktual. README-ja dhe ky dokument ndihmojnë për përgatitjen e raportit; demonstrimi i drejtpërdrejtë i artefakteve me profesorin do të bëhet gjatë prezantimit.

## 1. Problemi dhe përdoruesit

Menaxhimi i produkteve, loteve të stokut dhe porosive në mënyrë të ndarë mund të shkaktojë gabime në sasi, skadenca dhe status të dërgesave. HerbaBloom i bashkon këto procese në një aplikacion web për dyqanin dhe stafin.

Përdoruesit kryesorë janë:

- **Klientët**, që shohin katalogun, bëjnë porosi, ndjekin porosinë me kod dhe dërgojnë mesazhe.
- **Administratori**, që administron stafin, konfigurimin global, raportet dhe proceset e dyqanit.
- **Farmacisti**, që administron produkte/stok, porosi dhe mesazhe, pa qasje në raportet financiare.
- **Kurieri**, që sheh dhe përditëson vetëm dërgesat e caktuara sipas rrjedhës së porosisë.

## 2. Kërkesat funksionale

| ID | Kërkesa | Kriteri i verifikimit |
|---|---|---|
| FR-01 | Stafi kyçet me username dhe fjalëkalim; OTP dërgohet me email. | Fjalëkalimi i gabuar refuzohet; OTP i vlefshëm hap sesionin. |
| FR-02 | Administratori dhe farmacisti menaxhojnë produktet dhe lotet e stokut. | Sasia dhe skadenca ruhen te batch-et; stoku i vlefshëm lexohet nga pamja `me_produktet_stoku`. |
| FR-03 | Klienti mund të shfletojë produktet dhe të krijojë porosi online. | Porosia ruan artikujt, gjeneron kod gjurmimi dhe rezervon stok. |
| FR-04 | Stafi përpunon porositë dhe cakton kurier. | Ndryshimet ndjekin statuset e lejuara dhe regjistrohen në historikun e statusit. |
| FR-05 | Kurieri sheh vetëm porositë që i janë caktuar. | Kërkesa për porosi të pak caktuar refuzohet. |
| FR-06 | Klienti mund të kërkojë statusin me kod gjurmimi dhe të dërgojë mesazh. | Kodi i vlefshëm gjen porosinë; mesazhi ruhet te `me_mesazhet`. |
| FR-07 | Administratori menaxhon stafin dhe cilësimet globale. | Rolet jo-admin kanë qasje vetëm-lexim ose nuk kanë qasje, sipas faqes. |
| FR-08 | Sistemi paraqet raporte financiare vetëm për administratorin. | Farmacisti dhe kurieri nuk marrin fushat financiare në pamjet/API-në e stafit; gjurmimi publik kthen përmbledhjen e porosisë për klientin. |
| FR-09 | Anulimi i porosisë rikthen stokun në batch-et fillestare. | Transaksioni regjistron lëvizje të tipit anulim dhe nuk lejon gjendje të pjesshme. |
| FR-10 | Klienti mund të krijojë llogari, të shohë porositë e veta dhe të ruajë produkte të preferuara. | Llogaria lidhet me porositë përmes `klient_id`; endpoint-et e klientit kërkojnë sesion dhe veprimet e shkrimit token CSRF. |
| FR-11 | Klienti mund të zgjedhë preferencat për njoftime; administratori mund të konfigurojë sete/oferta me produkte të katalogut. | Pëlqimet dhe përbërja e seteve ruhen në databazë; çmimet dhe përbërësit validohen në server. |
| FR-12 | Dyqani paraqet katalog, kërkim, sete/oferta dhe bestseller-a. | Produktet dhe ofertat lexohen nga databaza; bestseller-at bazohen në shitje të porosive të dorëzuara. |
| FR-13 | Administratori mund të caktojë imazhe për produkte dhe oferta; dyqani mund të përdorë gjithashtu asete lokale. | Fotografitë e ngarkuara ruhen si asete lokale dhe faqet përdorin imazhin ose placeholder-in kur mungon. |
| FR-14 | Administratori monitoron hyrjet dhe sesionet e stafit/klientëve, tentativat e hyrjes dhe revokon sesionet. | Pamja ndodhet te seksioni “Hyrjet dhe sesionet” brenda `admin/perdoruesit.php`; vetëm administratori ka qasje. |
| FR-15 | Paneli dërgon njoftime administrative sipas rolit dhe ruan gjendjen e leximit për përdoruesit. | `me_admin_njoftimet` dhe `me_admin_njoftimet_lexuara` krijohen nga migrimi 005. |
| FR-16 | Administratori përdor Intelligence Center për analiza, FEFO, simulime, recalls, furnizime dhe audit replay. | Modulet mbështeten në të dhënat ekzistuese dhe tabelat e migrimit 004; simulimet nuk ndryshojnë stokun real. |

## 3. Kërkesat jofunksionale

- **NFR-01 – Mbrojtja e hyrjes:** Fjalëkalimet ruhen me hash; OTP ka skadim dhe kufi tentativash.
- **NFR-02 – Siguria e query-ve:** Vlerat e përdoruesit lidhen si parametra në PDO; nuk bashkohen në SQL si tekst.
- **NFR-03 – Siguria e sesionit:** Përdoret cookie `HttpOnly`, `SameSite=Lax`, sesion i rinovuar pas autentikimit dhe afat pasiv 30 minuta.
- **NFR-04 – Autorizimi:** Roli kontrollohet në server për çdo faqe/API-veprimi; kufizimi nuk mbështetet vetëm në ndërfaqe.
- **NFR-05 – Daljet HTML:** Vlerat e paraqitura në HTML kalojnë përmes `htmlspecialchars`.
- **NFR-06 – Integriteti i stokut:** Rezervimi dhe kthimi i stokut ekzekutohen në transaksione dhe regjistrohen në lëvizje.
- **NFR-07 – Konfigurimi:** Fjalëkalimet SMTP dhe konfigurimi DB jepen nga variablat e mjedisit, jo nga skedarët e versionuar.

## 4. Teknologjitë dhe arsyetimi

- **PHP 8 dhe PDO:** përdoren për logjikën e biznesit, validimin dhe qasjen parametrike në databazë; përshtaten me ambientin ekzistues Laragon.
- **MySQL 8:** ruan entitete relacionale me çelësa primarë, indekse, kufizime dhe transaksione.
- **HTML/CSS/JavaScript:** ndërtojnë dyqanin dhe panelin pa framework shtesë; CSS siguron paraqitjen responsive dhe temën pastel.
- **PHPMailer/SMTP:** përdoret për kodet OTP të hyrjes së stafit.
- **API REST me JSON:** mundëson komunikim të strukturuar për klientë të jashtëm, me kode HTTP dhe validim të ndarë nga paraqitja HTML.

## 5. Arkitektura

```mermaid
flowchart TD
    C[Klienti / shfletuesi] --> W[web/ - dyqani]
    S[Stafi / shfletuesi] --> A[admin/ - paneli]
    X[Klient API] --> R[api/ - JSON REST]
    W --> PHP[PHP - validim dhe logjikë biznesi]
    A --> PHP
    R --> PHP
    PHP --> PDO[PDO - query parametrike]
    PDO --> DB[(MySQL herbabloom_db)]
    PHP --> SMTP[SMTP - dërgimi OTP]
```

`db.php` inicializon sesionin, ndihmësit e sigurisë dhe një lidhje PDO. Faqet admin/web dhe API përdorin këtë lidhje. Ndarja e shtresave është logjike: ndërfaqja dërgon HTTP, PHP zbaton rregullat e biznesit dhe MySQL ruan të dhënat.

## 6. Modeli konceptual i të dhënave

Entitetet kryesore dhe lidhjet e deklaruara në databazën lokale janë:

```mermaid
erDiagram
    me_kategorite ||--o{ me_produktet : "kategoria_id"
    me_produktet ||--o{ me_stoku_batch : "produkt_id"
    me_produktet ||--o{ me_porosi_items : "produkt_id, opsional"
    me_porosite_online ||--o{ me_porosi_items : "porosia_id"
    me_porosite_online ||--o{ me_porosi_statuset : "porosia_id"
    me_perdoruesit o|--o{ me_porosite_online : "kurier_id, opsional"
    me_produktet ||--o{ me_stoku_levizjet : "produkt_id"
    me_stoku_batch o|--o{ me_stoku_levizjet : "batch_id, opsional"
    me_njoftimet ||--o{ me_njoftimet_lexuara : "njoftim_id"
    me_perdoruesit ||--o{ me_njoftimet_lexuara : "perdorues_id"
    me_perdoruesit ||--o{ me_otp_kodet : "perdorues_id"
    me_klientet ||--o{ me_porosite_online : "klient_id, opsional"
    me_klientet ||--o{ me_klient_favorites : "klient_id"
    me_klientet ||--o| me_klient_preferencat : "klient_id"
    me_ofertat ||--o{ me_oferta_items : "oferta_id"
    me_produktet ||--o{ me_oferta_items : "produkt_id"
    me_stoku_batch ||--o{ me_batch_recalls : "batch_id"
    me_perdoruesit o|--o{ me_batch_recalls : "recalled_by / released_by"
    me_produktet o|--o{ me_simulation_scenarios : "product_id"
    me_perdoruesit o|--o{ me_simulation_scenarios : "created_by"
    me_suppliers ||--o{ me_supply_orders : "supplier_id"
    me_supply_orders ||--o{ me_supply_order_items : "supply_order_id"
    me_produktet ||--o{ me_supply_order_items : "product_id"
    me_stoku_batch o|--o{ me_supply_order_items : "received_batch_id"
    me_perdoruesit o|--o{ me_activity_replay : "user_id"
```

- `id` është çelës primar në tabelat përkatëse; tabela `me_njoftimet_lexuara` përdor çelës të përbërë (`njoftim_id`, `perdorues_id`).
- Skema lokale vendos vlera unike për `sku`, `slug`, `username` dhe `kodi_gjurmimit`; batch-i ka unikësinë për çiftin (`produkt_id`, `nr_batch`).
- `me_porosi_items` lidh porositë me produktet dhe ruan emrin/çmimin historik të produktit në momentin e porosisë.
- `me_stoku_batch` është burimi i sasive dhe datave të skadencës; pamja `me_produktet_stoku` llogarit stokun e vlefshëm.
- `me_stoku_levizjet` ruan ngjarjet e stokut. Në skemën lokale `porosia_id` dhe `nga_user_id` nuk shfaqen si foreign key të deklaruara.
- Migrimi 005 shton njoftimet administrative dhe gjendjen e leximit; këto dy tabela lidhin rreshtat me ID-të e njoftimit/përdoruesit në PHP, pa foreign key të deklaruara.
- `me_user_sessions` ruan hash-in e sesionit dhe metadatat e hyrjes pa foreign key; migrimi 006 e shton në databazat ekzistuese. Tabela është gjithashtu në skemën për instalim të ri.
- Migrimi 004 shton recalls, skenarët, furnitorët/furnizimet dhe activity replay me foreign key-t e paraqitura më sipër. Këto tabela nuk janë pjesë e `database/schema.sql` dhe krijohen veçmas.

**Shënim për saktësinë:** `database/schema.sql` përmban skemën bazë të instalimit të ri, përfshirë klientët/ofertat, `me_web_design`, `me_user_sessions` dhe pamjen e stokut; nuk përmban rreshta katalogu, porosish, llogarish apo kredenciale. Migrimet 001–003 mbulojnë veçoritë e klientëve/ofertave dhe Visual Design Studio për databazat ekzistuese; ekzekuto vetëm strukturat që mungojnë. Migrimet 004 dhe 005 krijojnë veçmas tabelat e Intelligence Center dhe njoftimet administrative, kurse 006 siguron `me_user_sessions` në databazat ekzistuese. Imazhet e produkteve përdorin `me_produktet.imazhi`.

## 7. Fusha e projektit dhe kalimi në Raportin 2

Fusha aktuale përfshin panelin e stafit, menaxhimin e sesioneve brenda faqes së përdoruesve, njoftimet administrative, dyqanin responsive, API-në, porositë, menaxhimin e batch-eve, llogaritë e klientëve, të preferuarat, preferencat, bestseller-at, asetet vizuale, setet/ofertat dhe Visual Design Studio. Ballina përmban katër video lokale që kalojnë automatikisht në karusel; kontrollet manuale mbeten të disponueshme. Intelligence Center për administratorin përfshin analiza të stokut, FEFO, Digital Twin, recalls, furnizime dhe Activity Replay. Studioja ruan veçmas draftin dhe dizajnin e publikuar, me parapamje live për ballinën, katalogun dhe detajet e produktit. Integrimi me ofrues real pagesash/kuriersh nuk pretendohet; pagesa është me para në dorëzim dhe kurieri caktohet brenda sistemit.

Për Raportin 2 fokusi kalon te dëshmia e implementimit: lidhja PDO me databazën, endpoint-et JSON, validimi dhe gabimet HTTP, autorizimi sipas roleve, transaksionet e stokut dhe demonstrimi në klient API. Historiku në GitHub përmban disa commit-e, por nuk duhet paraqitur si histori e plotë e çdo faze të zhvillimit. Databaza lokale ekzistuese është kontrolluar dhe përdoret për projektin; demonstrimi me profesorin do të bëhet gjatë prezantimit.

## Shtesë për kalendarin e dërgesave

- Admini, farmacisti dhe kurieri shohin kalendarin; kurieri sheh vetëm ditët e veta.
- Planifikimi automatik grupon porositë sipas qytetit duke nisur nga pesë porosi dhe kufizon ditën e një kurieri në dhjetë porosi. Grupet më të vogla caktohen manualisht.
- Kurieri mund ta zhvendosë një ditë të ardhshme vetëm një herë, me arsye. Admini dhe farmacisti e shohin arsyen, ndërsa dita e re kyçet.

## Shtesë për headerin e panelit dhe njoftimet

- Header-i u shtua me lidhje të drejtpërdrejtë drejt dyqanit për adminin, farmacistin dhe kurierin.
- Njoftimet e kurierit filtrohen te porositë; admini dhe farmacisti vazhdojnë të marrin llojet e mëparshme të njoftimeve.
- Animacioni numerik është çaktivizuar në Dashboard, Raporte dhe të gjitha nënfaqet e Intelligence Center.

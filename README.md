# Multi-School E-Grade System

Class record at DepEd School Forms (SF1 hanggang SF10) para sa maraming paaralan: K-12 at College.
Plain PHP 8.1+ at MySQL/MariaDB lang. Walang framework at walang Composer, kaya puwedeng i-upload sa Hostinger gamit ang File Manager.

## Ano ang laman

- **Class record** ng bawat teacher: mga mag-aaral, gawain (Written Work, Performance Task, Exam), iskor, at kuwentadong marka.
- **Aking Advisory** ng adviser: listahan ng mag-aaral (isa-isa, paste, o CSV), enrolment status, attendance, health, mga aklat, core values, remedial.
- **School Forms**: SF1, SF2, SF3, SF4, SF5, SF5A, SF5B, SF6, SF7, SF8, SF9, SF10. Bawat isa ay may print view at Excel (.xlsx).
- Lalabas lang ang School Forms sa mga paaralang **K-12**. Nakatago ito sa College.

### Sino ang puwede sa alin

| Role | Kaya |
| --- | --- |
| SuperAdmin | Lahat ng paaralan, user, section, personnel; SF1, SF4, SF6, SF7, SF10; `migrate.php` |
| School Head | Sariling paaralan lang: mga section, personnel, at lahat ng School Forms |
| Adviser (teacher na naka-assign sa section) | Sariling section lang: Aking Advisory, SF1, SF2, SF3, SF5, SF5A/B, SF8, SF9, SF10 |
| Subject teacher | Sariling mga klase lang |

Server ang nagbabantay nito sa bawat page at bawat save, hindi lang pagtatago ng button.

## Bagong install (Hostinger)

1. Sa hPanel, gumawa ng **MySQL database** at user. Itala ang pangalan ng database, user, at password.
2. Sa **File Manager**, i-upload ang `multi-school-egrade.zip` sa folder ng site (hal. `public_html/egrade`) at i-extract.
3. Buksan sa browser ang `https://inyong-site/egrade/setup.php`.
4. Ilagay ang detalye ng database at gawin ang SuperAdmin account. Gagawin ng setup ang `config.php` at lahat ng table.
5. Mag-login. Sunod-sunod na gawin: **Mga Paaralan** → **Mga User** (teacher at school head) → **Mga Section** (may adviser).

Kusang nagsasara ang `setup.php` kapag may SuperAdmin na.

## Pag-upgrade ng live na site

Sundin nang sunod-sunod. Walang mabuburang datos.

1. **Mag-backup muna.** Sa phpMyAdmin, piliin ang database → **Export** → **Go**. Itabi ang `.sql` file.
2. **I-upload ang mga bagong file** gamit ang File Manager at i-extract sa ibabaw ng luma.
   **Huwag palitan ang `config.php`.** Wala ito sa zip, kaya ligtas ang i-extract.
3. Mag-login bilang **SuperAdmin** at buksan ang `https://inyong-site/egrade/migrate.php`.
   Pindutin ang button na **Patakbuhin ang ... na migration**. Isang beses lang tatakbo ang bawat migration.
4. Kapag nakasulat na "Wala nang kailangang i-upgrade", tapos na.

Kung may error sa hakbang 3, i-import ang backup sa phpMyAdmin at ibalik ang lumang files.

## Kusang pag-update mula sa GitHub (Hostinger Git)

Kapag nakakabit ang folder ng app sa GitHub repo (hPanel → Advanced → Git, naka-on ang auto-deployment), kusang lalabas sa site ang bawat pagbabagong na-push sa branch. Hindi na kailangang mag-upload ng zip.

- Wala sa GitHub ang `config.php`. Para hindi ito mawala kapag pinalitan ng deploy ang folder, maglagay ng kopya nito na pinangalanang **`egrade-config.php`** sa labas ng `public_html` (hal. sa home folder ng hosting account). Hahanapin ito ng system kapag walang `config.php` sa folder ng app.
- Kapag may bagong migration, buksan pa rin ang `migrate.php` bilang SuperAdmin pagkatapos ng deploy.

## Daloy ng trabaho ng teacher (v1.8 pataas)

Paaralan → Section → Learners + Subjects → Class Record kada subject kada term.

1. **Section.** Sa "Aking Advisory", pindutin ang **Bagong Section** (modal). Ang teacher ay pumipili kung *Adviser* o *Subject Teacher* siya; ang School Head/SuperAdmin ay pumipili ng adviser. Ang School Head, Region at Division ay galing sa profile ng paaralan.
2. **Learners.** Tab na *Learners*: isa-isa, SF1 Sheet, paste/CSV, o **Import mula sa SF1 Excel** (`advisory_sf1.php`: kusang hinahanap ang hanay ng header, may preview, saka inilalagay).
3. **Subjects.** Tab na *Subjects* (`advisory_subjects.php`): bawat subject ay may sariling class record, pangalan ng subject teacher (o "Gamitin ang Adviser") at bigat. Ang bagong subject ay kusang nilalagyan ng preset ng DepEd; **hindi ginagalaw ang bigat ng mga dati nang klase**.
4. **Class Record** (`class.php`): mga gawain (WW, PT, QA na may HPS), grid ng iskor (type, **paste mula sa Excel**, o **upload** gamit ang template), tab na *Ayos at Ulat* (bigat, mga pumipirma, **Lock/Unlock**), **manual na marka** na may markang "manual" at "Ibalik sa auto-calculation".
5. **Mga ulat** (`class_report.php`, A4 landscape): Grading Sheet kada term at Summary of Grades per Term with Ranking (numero o letra, Male/Female).
6. **Consolidator** (`consolidator.php`, School Head at SuperAdmin): MPS, mean, median, SD, pumasa at antas kada subject at section; General Average at status kada section at learner.
7. **Mga tala ng learner**: Attendance, Health, Core Values, **Reading (Phil-IRI)**, **Behavior**, at buod na `learner_record.php`.

### Computation (iisang lugar: `inc/grading.php`)

PS = kabuuang iskor ÷ kabuuang HPS × 100 · WS = PS × bigat · Initial Grade = kabuuan ng WS · Transmuted Grade = talahanayan ng DepEd (`transmute()`). MAPEH = average ng mga bahagi (`average_grade()`). Ranggo: `rank_grades()` (magkapareho ang ranggo ng magkatabla). Ang bigat ng subject (`classes.weights`) ang ginagamit kung mayroon; kung wala, ang default ng paaralan. Ang manual na marka ay nasa `grade_overrides` at ginagamit din ng School Forms.

### Itsura at gamit (v1.15)

- **Design system** (`assets/style.css`): mga kulay at kanto bilang CSS variable; madilim na tema (sumusunod sa device, o sa toggle na naka-save sa `localStorage`).
- **Mga component** (`inc/views/components.php`): `page_hero()`, `stat_card()`, `empty_state()`, `breadcrumb()`, `status_badge()`, `progress_bar()`.
- **Paghahanap** (`search.php`): learner, section at klase na hawak lang ng user (parehong access check sa server).
- **Class Record**: autosave kada cell (JSON, may CSRF; 423 kapag naka-lock), progress bar kada term, nakadikit na header at pangalan.
- **PWA**: `manifest.json`, mga icon, at `sw.js` na **static na file lang** ang ini-cache; hindi kailanman ang mga page.
- **Logo ng paaralan**: ina-upload ng SuperAdmin sa Mga Paaralan (PNG/JPG, hanggang 300 KB); lumalabas sa login (`login.php?s=SCHOOL_ID`) at sa header ng Grading Sheet, Summary, Consolidator, Learner's Record at Reading Profile. Hindi ginalaw ang opisyal na layout ng SF1-SF10.
- **Ano ang bago** (`whatsnew.php`): galing sa `inc/changelog.php`; lumalabas nang isang beses kada bersyon sa bawat device.

### Mga Patakaran sa Grading (`rules.php`, SuperAdmin lang)

Lahat ng threshold ay nasa iisang settings table na `grading_rules` at binabago sa **Mga Patakaran** sa menu: passing grade, descriptor ng marka, bilang ng bagsak para sa remedial at mga label ng Action Taken, honors (at pinakamababang marka kada subject), paraan sa tabla ng ranggo (1,1,3 o 1,1,2), ilang magkakasunod na absent ang ifa-flag sa SF2, MPS passing %, at mga antas ng Phil-IRI. Ang default ay DepEd Order No. 8, s. 2015 (descriptor at promotion) at No. 36, s. 2016 (honors). May "Ibalik sa default". Ang Class Record, Consolidator at lahat ng School Form ay kumukuha rito, kaya iisa ang resulta.

Mga test na kinuwenta nang mano-mano: `php tests/grading_test.php` (walang database na kailangan).

### Kaligtasan ng datos

- **Recycle Bin** (`recycle.php`): ang binurang class record, learner ng klase, learner ng section, at section ay kinokopya muna sa `recycle_bin` bago burahin. Sa pagbabalik, walang napapatungan. SuperAdmin: lahat; School Head: paaralan niya; teacher: ang siya ang nagbura.
- **Export/Import ng section** (`section_data.php`): JSON. Ang import ay pagsasanib na nagdaragdag lang ng wala pa; hindi nito binubura o pinapalitan ang iskor na nasa system na.
- **Backup** (`backup.php`, SuperAdmin): "Backup ngayon", pag-download ng `.sql.gz`, at kusang isang backup kada araw (sa unang bukas ng Dashboard ng SuperAdmin o School Head; 7 araw-araw at 10 manual ang itinatago). Pag-restore: i-import ang file sa phpMyAdmin.
- Kapag may migration na hindi pa napapatakbo pagkatapos ng deploy, dinadala ang SuperAdmin sa "I-upgrade ang Database" at pinaghihintay ang ibang user (walang error na lalabas).

### Mga migration

| File | Laman |
|---|---|
| `003_class_record.sql` | `classes.weights`, `locked`, `signatories`, `subject_teacher`; `schools.contact`, `motto`; table na `grade_overrides` |
| `004_section_workflow.sql` | `sections.created_by` |
| `005_data_safety.sql` | mga table na `recycle_bin` at `backups` |
| `006_learner_records.sql` | mga table na `behavior_logs` at `reading_records` |
| `007_grading_rules.sql` | table na `grading_rules`; dagdag na status ng enrolment na `nls` (No Longer in School) |
| `008_school_logos.sql` | table na `school_logos` (logo ng paaralan); bagong table lang, walang binabagong datos |

Walang binubura ang alinman sa mga ito.

## Paano gamitin ang School Forms

1. **SuperAdmin o School Head:** gumawa ng section sa **Mga Section** at pumili ng adviser.
2. **Adviser:** sa **Aking Advisory**, ilagay ang mga mag-aaral. Puwedeng i-paste mula sa Excel (sundin ang ayos ng SF1) o mag-upload ng CSV.
3. **Subject teacher:** sa klase, buksan ang **I-link sa section**, piliin ang section at ang **learning area**. Kusang papasok ang mga mag-aaral ng section sa class record.
4. Mag-encode ng iskor gaya ng dati. Kukunin ng SF5, SF6, SF9, at SF10 ang marka mula sa class record. Walang hiwalay na pagkuwenta.
5. **Adviser:** attendance kada buwan (pindutin ang cell: blangko = present, x = absent, T = tardy), health, aklat, core values.
6. Buksan ang **School Forms**, piliin ang section at buwan, tapos **Tingnan / I-print** o **I-download (Excel)**.

Kapag may kulang (hal. walang marka sa isang term), **blangko** ang lalabas, hindi zero, at may kahong **"Kulang pa"** sa itaas ng print view na naglilista nito.

Ang mga lumang klase na hindi naka-link sa section ay gumagana pa rin gaya ng dati.

## Mga patakarang sinusunod

**K-12** (ang mga numero sa ibaba ay default; nababago sa **Mga Patakaran**)

- Tatlong term. Final Grade = average ng tatlong term.
- Descriptor (DepEd Order No. 8, s. 2015): Outstanding 90-100, Very Satisfactory 85-89, Satisfactory 80-84, Fairly Satisfactory 75-79, Did Not Meet Expectations below 75.
- Pasado ang Final Grade na 75 pataas.
- Promotion: pasado lahat = PROMOTED; 1-2 bagsak = CONDITIONAL (remedial); 3 pataas = RETAINED.
- Honors (DepEd Order No. 36, s. 2016): With Honors 90-94, With High Honors 95-97, With Highest Honors 98-100, at walang Final Grade na mas mababa sa 85 (patakaran ng paaralan, nababago).
- Promotion: pasado sa lahat = Promoted; bagsak sa 1 o 2 = Summer Remedial Class; bagsak sa higit sa 2 = Retained.
- MAPEH: average ng mga bahagi nito; pasado kapag 75 ang average.

Nasa iisang file ang mga label na ito: `inc/sf_config.php`. Doon din ang listahan ng learning area kada grade level.

**Mga setting kada paaralan** (Mga Paaralan → I-edit): bigat ng Written Work / Performance Task / Exam, kung gagamit ng transmutation, pasadong marka, at simula at katapusan ng school year.

> **Pakisuri po:** ang default ng K-12 ay 40% / 40% / 20% na may transmutation. Ang default ng College ay Prelim, Midterm, Finals na 30% / 30% / 40% na walang transmutation. Palitan sa setting ng paaralan kung iba ang ginagamit ninyo.

## SF2: paano kinukuwenta

- Average Daily Attendance (ADA) = kabuuang araw-araw na pumasok ÷ bilang ng araw ng klase.
- Percentage of Attendance = ADA ÷ registered learners sa katapusan ng buwan × 100.
- Percentage of Enrolment = registered learners sa katapusan ng buwan ÷ enrolment sa unang Biyernes ng school year × 100.
- Dalawang decimal lahat.

## Mga folder

| Folder / file | Gamit |
| --- | --- |
| `inc/` | Mga function (database, login, pagkuwenta, School Forms). Hindi nabubuksan sa browser. |
| `inc/sf_config.php` | Mga label ng polisiya, learning area, at kung sino ang puwede sa bawat form |
| `inc/vendor/SimpleXLSXGen.php` | Maliit na library para sa Excel (MIT license, kasama ang lisensya) |
| `install/migrations/` | Mga pagbabago sa database, sunod-sunod |
| `install/schema.sql` | Buong database para sa bagong install |
| `tests/` | Sample data at mga test. Hindi kasama sa deploy zip. |
| `reference/school-forms/` | Mga opisyal na template na pinagbatayan. Hindi kasama sa deploy zip. |

## Para sa developer: pag-test

Kailangan ng PHP 8.1+ (may `pdo_mysql`, `zip`, `curl`) at isang **hiwalay na test database** na may "test" sa pangalan.
Buburahin ng seed ang lahat ng laman nito, kaya huwag gamitin ang totoong database.

```bash
cp tests/config.test.php.sample tests/config.test.php
```

Ilagay ang detalye ng test database sa `tests/config.test.php`, tapos:

```bash
php tests/seed.php
```

```bash
php tests/e2e.php
```

Gumagawa ang seed ng 3 paaralan, 2 section, at 41 kunwaring learner na may marka sa 3 term, attendance ng Hunyo, at health records.
Sinusubok din nito ang upgrade: inilalagay muna ang lumang database (001), saka pinapatakbo ang migration 002.
Binubuksan ng `e2e.php` ang bawat page at bawat Excel export bilang bawat role at sinusuri na walang PHP error,
tama ang mga kabuuan (SF2, SF4, SF5, SF6), at naka-block ang maling role.

Para sa pagsubok ng bilis (paaralang may 2,000 learner):

```bash
php tests/seed_big.php
```

```bash
php tests/e2e.php --big
```

Puro kunwari ang sample data. Huwag maglagay ng totoong pangalan o LRN ng mag-aaral sa repository.

## Mga alam na limitasyon

- Hindi pa kasama ang descriptive (hindi numero) na pagmamarka para sa Kinder at Grade 1.
- SF2: iisa lang ang marka ng tardy (walang hiwalay na "late" at "cutting classes").
- SF5B: mano-manong pupunan ang "Completed SHS in 2 SYs" at "National Certification Level".
- SHS: may 1st at 2nd semester ang mga klase pero tatlong term pa rin ang pagmamarka sa bawat klase.
- Ang BMI at Height-for-Age ay ayon sa WHO Growth Reference 2007 (edad 5 hanggang 19). Blangko ang kategorya kapag labas dito ang edad.
- Mga form na ginawa nang walang opisyal na template sa `reference/`: SF3, SF4, SF5A, SF5B, SF6, SF7, SF8, SF9. Kilalang ayos ng DepEd ang sinunod. Kapag may opisyal na file na kayo para sa SY 2026-2027, ilagay sa `reference/school-forms/` para maitapat.

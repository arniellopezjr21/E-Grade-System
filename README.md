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

**K-12: DepEd Order No. 015, s. 2026** (simula SY 2026-2027)

- Tatlong term. Final Grade = average ng tatlong term.
- Descriptor: Advancing 90-100, Benchmarking 80-89, Connecting 75-79, Developing 65-74, Emerging below 65.
- Pasado ang Final Grade na 75 pataas.
- Academic Excellence: General Average 90 pataas at walang Final Grade na mas mababa sa 80.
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

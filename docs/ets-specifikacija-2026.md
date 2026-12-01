# ETS — specifikacija obračuna za poresku 2026.

Stanje: 01.12.2026, verzija 2 (sva otvorena pitanja zatvorena). Izvori: beleške sa sastanka sa klijentom, odgovori klijenta na pitanja, postojeći kod (`us-tax-calculator-2025.php`, commit `9702168`). Pravila za 2025. su opisana u `ets-pravila-po-drzavama.md`.

## 1. Opšta pravila

**Izbor godine**

- Forma dobija izbor poreske godine: 2025 ili 2026.
- 2025 ostaje po postojećoj logici, uz ispravke grešaka iz odeljka 6.
- Sva pravila ispod važe za 2026.

**Oznake**

- `G` = Total income
- `W` = State withholding
- `Rez` = porez − W. Negativno = povraćaj, pozitivno = dug. Važi za sve države, uključujući Idaho.
- "Pun povraćaj" = porez 0, `Rez = −W`.
- R = rezident, NR = nerezident. Gde nije razdvojeno, formula je ista za oba.

**Zaokruživanje (federal i state)**

- Sve međukorake računati sa centima, bez zaokruživanja.
- Zaokružuje se samo konačni iznos, na ceo dolar: 0,01–0,49 naniže, 0,50–0,99 naviše.
- Zamenjuje sadašnji `ceil()`.

**Razredi i krediti**

- Svi razredi za 2026. računaju se marginalno (zbir po segmentima), jednom zajedničkom funkcijom. Nema `base_tax` vrednosti, pa nema ni skokova na granicama.
- Granica "do X" znači: deo oporezivog prihoda do X ide po toj stopi.
- Oporezivi prihod se nikad ne spušta ispod 0.
- Porez posle kredita ne ide ispod 0.

**Podešavanja u adminu**

- Sve vrednosti (odbici, stope, razredi, pragovi, krediti) čuvaju se po godini i menjaju se u WP adminu. Ništa od toga ne sme biti fiksirano u kodu metoda.
- Vrednosti u ovom dokumentu su podrazumevane za 2026.
- Klijent je izričito tražio da ostanu izmenjivi: Vermont odbitak, Maryland odbitak, South Carolina odbitak.

## 2. Federalni obračun 2026

- R: oporezivo = G − 16.100
- NR: oporezivo = G − W (state withholding), bez standardnog odbitka
- Razredi (oba): 10% do 12.400; 12% do 50.400; 22% do 105.700; 24% do 201.775; 32% do 256.225; 35% do 640.600; 37% preko
- Rez = porez − federal withholding
- Izmena u odnosu na 2025: NR dobija i razrede 32/35/37% (do sada se prihod preko gornje granice nije oporezivao)

## 3. Države bez poreza

AK, FL, NV, NH, SD, TN, TX, WA, WY i DC: pun povraćaj.

## 4. Pravila po državama

### AL — Alabama
- Standardni odbitak zavisi od G:
  - G do 25.999: 3.000
  - od 26.000: smanjuje se za 25 na svakih započetih 500 (26.000–26.499 → 2.975; 26.500–26.999 → 2.950; …)
  - od 35.500: 2.500 (minimum)
  - formula: `max(2.500, 3.000 − 25 × (floor((G − 26.000) / 500) + 1))` za G ≥ 26.000
- Lični odbitak: 1.500
- Oporezivo = G − standardni odbitak − 1.500
- Razredi: 2% do 500; 4% do 3.000; 5% preko
- NR isto kao R (više se ne oduzima federalni povraćaj)

### AR — Arkansas
- R: oporezivo = G − 15.083
- NR: oporezivo = G − 2.470
- Razredi: 0% do 5.600; 2% do 11.200; 3% do 16.000; 3,4% do 26.400; 3,7% preko
- Tabela iz beleški važi do 94.700. Iznad toga se nastavlja 3,7%; klijent ne očekuje korisnike sa takvim prihodom.
- Kredit: 29 (bilo 89)

### AZ — Arizona
- (G − 16.100) × 2,5%

### CA — California
- Oporezivo = G − 5.900
- Razredi: 1% do 11.456; 2% do 27.157; 4% do 42.861; 6% do 59.498; 8% do 75.197; 9,3% do 384.109; 10,3% do 460.927; 11,3% do 768.213; 12,3% do 1.000.000; 13,3% preko
- Kredit: 158. Ako je porez posle kredita ≤ 0 → pun povraćaj

### CO — Colorado
- R: (G − 16.100) × 4,4%
- NR: G × 4,4% (bez odbitka; stopa više nije 4,25%)

### CT — Connecticut
- G ≤ 15.000 → pun povraćaj
- Oporezivo = G − 15.000
- Razredi: 2% do 10.000; 4,5% do 50.000; 5,5% do 100.000; 6% preko

### DE — Delaware
- R (bez promene): G ≤ 9.400 → pun povraćaj; oporezivo = G − 3.250
- NR: nema praga 9.400; oporezivo = G − 3.250
- Razredi: 0% do 2.000; 2,2% do 5.000; 3,9% do 10.000; 4,8% do 20.000; 5,2% do 25.000; 5,55% do 60.000; 6,6% preko
- Kredit: 110 (R i NR). Ako je porez posle kredita ≤ 0 → pun povraćaj

### GE — Georgia
- (G − 15.000) × 4,99%
- Nema kredita. NR isto kao R (ukida se G − W i kredit 300)

### HI — Hawaii
- Oporezivo = G − 8.000 − 1.144
- Razredi: 1,4% do 9.600; 3,2% do 14.400; 5,5% do 19.200; 6,4% do 24.000; 6,8% do 36.000; 7,2% do 48.000; 7,6% do 125.000; 7,9% preko
- NR isto kao R (NR sada dobija i standardni odbitak)

### IA — Iowa
- R: (G − 16.100) × 3,8% − 40
- NR: G × 3,8% − 40

### ID — Idaho
- R: oporezivo = G − 16.100 − 4.811
- NR: oporezivo = G − 4.811
- Porez = oporezivo × 5,3% + 10 (Permanent Building Fund)
- Rez = porez − W (ispravljen znak)

### IL — Illinois
- (G − 2.925) × 4,95%

### KS — Kansas (nova)
- Oporezivo = G − 3.605 − 9.160
- Razredi: 5,2% do 23.000; 5,58% preko

### KY — Kentucky
- Oporezivo = G − 3.360; porez = 3,5%
- Kredit (bez promene): oporezivo ≤ 15.650 → 100% poreza; do 20.865 → 80%; inače 0

### LA — Louisiana
- (G − 12.875) × 3%

### MA — Massachusetts
- G ≤ 8.000 → pun povraćaj
- (G − 8.400) × 5%

### MD — Maryland
- G < 16.100 → pun povraćaj
- Oporezivo = G − 6.550 (isto kao 2025, izmenjivo u adminu)
- State porez: 2% do 1.000; 3% do 2.000; 4% do 3.000; 4,75% do 100.000; 5% preko
- Lokalni porez: 2,25% × oporezivo
- Rez = state + lokalni − W

### ME — Maine
- R: oporezivo = G − 20.600
- NR: oporezivo = G − 5.300
- Razredi: 5,8% do 27.450; 6,75% do 64.850; 7,15% preko

### MI — Michigan
- (G − 5.900) × 4,25%

### MN — Minnesota
- Oporezivo = G − 15.300
- Razredi: 5,35% do 33.310; 6,8% do 109.430; 7,85% do 203.150; 9,85% preko

### MO — Missouri
- R: oporezivo = G − 16.100
- NR (formula bez promene): oporezivo = G − (federalni porez × p); p prema iznosu federalnog poreza: do 25.000 → 35%; do 50.000 → 25%; do 100.000 → 15%; do 125.000 → 5%; preko → 0%
- Razredi: 0% do 1.348; 2% do 2.696; 2,5% do 4.044; 3% do 5.392; 3,5% do 6.740; 4% do 8.088; 4,5% do 9.436; 4,7% preko

### MT — Montana
- R: oporezivo = G − 16.100
- NR: oporezivo = G − W (bilo G + W, što je greška). Važi samo za Montanu.
- Razredi: 4,7% do 47.500; 5,65% preko

### NC — North Carolina
- (G − 12.750) × 3,99%

### ND — North Dakota
- Oporezivo = G − 16.100
- NR isto kao R (ukida se G − W)
- Razredi: 0% do 48.475; 1,95% do 244.825; 2,5% preko

### NJ — New Jersey
- G ≤ 10.000 → pun povraćaj
- Oporezivo = G − 1.000
- Razredi po zvaničnoj tabeli, od nule: 1,4% do 20.000; 1,75% do 35.000; 3,5% do 40.000; 5,525% do 75.000; 6,37% do 500.000; 8,97% do 1.000.000; 10,75% preko
- Ukida se drugi prag (oporezivo < 10.000 → pun povraćaj), pa prihod između 10.000 i 11.000 više nije oslobođen

### NM — New Mexico (nova)
- R: oporezivo = G − 16.100
- NR: oporezivo = G
- Razredi: 1,5% do 5.500; 3,2% do 16.500; 4,3% do 33.500; 4,7% do 66.500; 4,9% do 210.000; 5,9% preko

### NY — New York
- Oporezivo = G − 8.000
- Razredi: 3,9% do 8.500; 4,4% do 11.700; 5,15% do 13.900; 5,4% do 80.650; 5,9% do 215.400; 6,85% do 1.077.550; 9,65% do 5.000.000; 10,3% do 25.000.000; 10,9% preko
- Kredit prema G (bez promene): do 10.000 → 65; do 20.000 → 50; do 28.000 → 30; preko → 0 (granice bez rupa)
- Ako je porez posle kredita ≤ 0 → pun povraćaj

### OH — Ohio
- Oporezivo = G − 2.400
- Oporezivo ≤ 26.050 → porez 0
- Oporezivo > 26.050 → porez = 342 + 2,75% × (oporezivo − 26.050)
- Nema više razreda preko 100.000

### OR — Oregon
- R: oporezivo = G − 2.910 − izračunati federalni porez
- NR: oporezivo = G − izračunati federalni porez
- Razredi: 4,75% do 4.550; 6,75% do 11.400; 8,75% do 125.000; 9,9% preko
- R: porez − 263; ako je negativno → pun povraćaj
- NR: bez kredita

### PA — Pennsylvania
- G ≤ 6.500 → pun povraćaj
- Inače G × 3,07%

### RI — Rhode Island
- R: oporezivo = G − 16.450
- NR: oporezivo = G − 5.250
- Razredi: 3,75% do 81.400; 4,75% do 185.150; 5,99% preko

### SC — South Carolina
- R: oporezivo = G − 15.000 (fiksno, izmenjivo u adminu)
- NR: oporezivo = G
- Oporezivo < 30.000 → 1,99% × oporezivo
- Oporezivo ≥ 30.000 → 5,21% × oporezivo − 966

### UT — Utah
- UT porez = G × 4,45%
- R: kredit = 966 − 1,3% × (G − 18.696), najmanje 0, najviše 966
- NR: bez kredita
- State porez = UT porez − kredit; ako je ≤ 0 → pun povraćaj
- Prag 18.696 je izveden iz povećanja u tabelama za obustave za 2026, nije preuzet iz obrasca TC-40

### VA — Virginia
- R: oporezivo = G − 8.750 − 930
- NR: oporezivo = G − 930
- Razredi: 2% do 3.000; 3% do 5.000; 5% do 17.000; 5,75% preko
- Ako je G ≤ 15.600: porez − 300

### VT — Vermont
- Oporezivo = G − 12.950 (isto kao 2025, izmenjivo u adminu)
- Razredi: 3,35% do 49.950; 6,6% do 121.100; 7,6% do 252.650; 8,75% preko
- Nulti razred (do 3.825) se ukida

### WI — Wisconsin
- R: oporezivo = G − 13.560 − 700
- NR: oporezivo = G − 700
- Razredi: 3,5% do 15.110; 4,4% do 51.950; 5,3% do 332.720; 7,65% preko

### WV — West Virginia (nova)
- Oporezivo = G − 2.000
- Razredi: 2,11% do 10.000; 2,81% do 25.000; 3,16% do 40.000; 4,22% do 60.000; 4,58% preko

## 5. Odluke klijenta (01.12.2026)

| # | Tema | Odluka |
|---|---|---|
| 1 | Arkansas | Odbitak 15.083 za rezidenta ostaje. Prihodi preko 94.700 se ne očekuju; nastavlja se 3,7%. |
| 2 | Massachusetts | Odbitak 8.400. |
| 3 | North Dakota | Granice 48.475 / 244.825 važe za 2026. |
| 4 | Vermont | Odbitak ostaje 12.950, izmenjiv u adminu. |
| 5 | Maryland | Odbitak ostaje 6.550, izmenjiv u adminu. |
| 6 | South Carolina | Odbitak 15.000 fiksno, izmenjiv u adminu. |
| 7 | Ohio | 2,75% na sve preko 26.050; 342 samo iznad tog praga. |
| 8 | Utah | Kredit 966 sa umanjenjem od 1,3%, prag 18.696. |
| 9 | Delaware | Nerezident zadržava odbitak 3.250 i kredit 110, bez praga 9.400. |
| 10 | Montana | NR osnovica = G − W, samo za Montanu. |
| 11 | Sve države | Porez posle kredita ne ide ispod 0. |
| 12 | DC | Ostaje pun povraćaj. |
| 13 | New Jersey | Po zvaničnoj tabeli: 1,4% od nule kad je prihod preko 10.000. |

Napomena: vrednosti pod 1, 2, 4, 5 i 6 odstupaju od zvaničnih iznosa koje sam našao ili nisu proverene za 2026. Unete su po odluci klijenta.

## 6. Ispravke za 2025

- Idaho: znak rezultata (sada je W − porez).
- Ohio: 342 se dodaje i kad je oporezivo ispod 26.050.
- Zaokruživanje po novom pravilu umesto `ceil()`.
- Federal NR: dodati razrede 32/35/37%.
- Sve ostalo za 2025. ostaje kako jeste.

## 7. Države koje i dalje nisu pokrivene

IN, MS, NE, OK.

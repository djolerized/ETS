# ETS — pravila obračuna state poreza po državama (kako je u kodu)

Izvor: `us-tax-calculator-2025.php`, repo `djolerized/ETS`, grana `main`, commit `9702168` (30.03.2026). Ovo je opis onoga što kod **stvarno radi**, ne onoga što poreski zakon kaže. Vrednosti su podrazumevane iz `defaults_states()`; ako su u WP adminu promenjene, važe sačuvane.

## 1. Zajednička pravila

**Oznake**

- `G` = Total income (unos korisnika)
- `W` = State withholding
- `Rez` = `tax_diff` = porez − W. Negativno = povraćaj, pozitivno = dug.
- "Pun povraćaj" = porez 0, `Rez = −W`.

**Tok**

- Za svaki unos računaju se oba scenarija (rezident i nerezident) i prikazuju u dve kolone.
- Prikazani iznos je `ceil(abs(Rez))`, dakle uvek zaokružen naviše na ceo dolar.
- Oporezivi prihod se spušta na 0 ako je negativan, osim gde je drugačije navedeno.

**Dva načina primene razreda**

- **Tablični** (`apply_brackets`): nađe se jedan red u koji upada oporezivi prihod, porez = `base_tax + (oporezivo − min) × stopa`. Tačnost zavisi od toga da li je `base_tax` dobro unet.
- **Marginalni**: sabira se porez po segmentima, `base_tax` se ignoriše.

**Generička putanja** (AZ, MA, MI, NC, NJ)

1. Odbitak: `deduction_resident` / `deduction_nonresident` ako postoje, inače `state_deduction`.
2. Oporezivo = max(0, G − odbitak).
3. Ako postoji `full_refund_threshold` i oporezivo < prag → pun povraćaj.
4. Flat stopa ili tablični razredi.
5. `Rez = porez − W − personal_credit`.

**Federalni obračun** (ulazi u AL, OR, MO)

- Rezident: G − 15.750, razredi 10/12/22/24/32/35/37% (granice 11.925 / 48.475 / 103.350 / 197.300 / 250.525 / 626.350).
- Nerezident: G − W (state withholding), razredi samo 10/12/22/24%.

## 2. Države bez poreza

AK, FL, NV, NH, SD, TN, TX, WA, WY i DC: porez 0, pun povraćaj W. Isto za rezidente i nerezidente.

## 3. Pravila po državama

"R" = rezident, "NR" = nerezident. Gde nije navedeno, formula je ista za oba.

### AL — Alabama
- R: oporezivo = G − 3.000 − 1.500
- NR: oporezivo = G − 3.000 − 1.500 − federalni povraćaj (iz NR federalnog obračuna, samo ako je povraćaj)
- Marginalno, fiksirano u kodu: 2% do 500, 4% od 500 do 3.000, 5% preko
- Rez = porez − W

### AR — Arkansas
- Oporezivo = G (bez odbitka)
- Marginalno: 2% do 4.500, 3,9% preko
- Konačni porez = porez − 89 (kredit), bez donje granice
- Rez = konačni porez − W

### AZ — Arizona (generička)
- Oporezivo = G − 15.600; porez = 4,4%
- Rez = porez − W

### CA — California
- Oporezivo = G − 5.706
- Tablično: 1% do 10.756; 2% do 25.499; 4% do 40.245; 6% do 55.866; 8% do 70.606; 9,3% preko (i preko 360.659 ostaje 9,3%)
- Porez posle kredita = porez − 153; ako je ≤ 0 → pun povraćaj
- Rez = porez posle kredita − W

### CO — Colorado
- R: (G − 15.600) × 4,4%
- NR: G × 4,25%, bez odbitka
- Rez = porez − W

### CT — Connecticut
- G ≤ 15.000 → pun povraćaj (prag fiksiran u kodu)
- Oporezivo = G − 15.000
- Tablično: 2% do 10.000; 4,5% do 50.000; 5,5% do 100.000; 6% preko
- Rez = porez − W

### DE — Delaware
- Sve vrednosti fiksirane u kodu, admin podešavanja se ne čitaju
- G ≤ 9.400 → pun povraćaj
- Oporezivo = G − 3.250
- 0% do 2.000; 2,2% do 5.000; 3,9% do 10.000; 4,8% do 20.000; 5,2% do 25.000; 5,55% do 60.000; 6,6% preko
- Porez − 110 (kredit); ako je ≤ 0 → pun povraćaj
- Rez = porez posle kredita − W

### GE — Georgia (kod koristi GE umesto GA)
- R: (G − 12.000) × 5,19%; Rez = porez − W
- NR: (G − W) × 5,19%; Rez = porez − W − 300

### HI — Hawaii
- R: oporezivo = G − 4.400 − 1.144
- NR: oporezivo = G − 1.144
- Marginalno, fiksirano u kodu: 1,4% do 9.600; 3,2% do 14.400; 5,5% do 19.200; 6,4% do 24.000; 6,8% do 36.000; 7,2% do 48.000; 7,6% do 125.000; 7,9% preko
- Rez = porez − W

### IA — Iowa
- R: oporezivo = G − W
- NR: oporezivo = G − 15.750 (federalni standardni odbitak)
- Porez = 3,8%, minus 40 (kredit), bez donje granice
- Rez = konačni porez − W

### ID — Idaho
- R: oporezivo = G − 15.000 − 4.811
- NR: oporezivo = G − 4.811 (4.811 fiksirano u kodu)
- Porez = 5,3% + 10 (Permanent Building Fund)
- Rez = **W − porez** (obrnut znak u odnosu na sve ostale države, vidi odeljak 4)

### IL — Illinois
- (G − 2.850) × 4,95%
- Rez = porez − W

### KY — Kentucky
- Oporezivo = G − 3.270; porez = 4%
- Kredit: oporezivo ≤ 15.650 → 100% poreza; do 20.865 → 80% poreza; inače 0 (pragovi fiksirani u kodu)
- Rez = (porez − kredit) − W

### LA — Louisiana
- (G − 12.500) × 3%
- Rez = porez − W

### MA — Massachusetts (generička)
- (G − 1.000) × 5%
- Rez = porez − W

### MD — Maryland
- G < 15.650 → pun povraćaj
- Oporezivo = G − 6.550
- State porez, fiksirano u kodu: 2% do 1.000; 3% do 2.000; 4% do 3.000; 4,75% do 100.000; preko toga 4.697,75 + 5%
- Lokalni porez = 2,25% × oporezivo (i R i NR)
- Rez = state + lokalni − W

### ME — Maine
- R: oporezivo = G − 20.150
- NR: oporezivo = G − 5.150
- Marginalno: 5,8% do 26.800; 6,75% do 63.450; 7,15% preko
- Rez = porez − W

### MI — Michigan (generička)
- (G − 5.800) × 4,25%
- Rez = porez − W

### MN — Minnesota
- Oporezivo = G − 14.950
- Marginalno: 5,35% do 32.570; 6,8% do 106.990; 7,85% do 198.630; 9,85% preko
- Rez = porez − W

### MO — Missouri
- R: oporezivo = G − 15.750
- NR: oporezivo = G − (federalni porez × p), gde p zavisi od **iznosa federalnog poreza**: do 25.000 → 35%; do 50.000 → 25%; do 100.000 → 15%; do 125.000 → 5%; preko → 0%. Standardni odbitak se ne primenjuje.
- Tablično: 0% do 1.313; 2% do 2.626; 2,5% do 3.939; 3% do 5.252; 3,5% do 6.565; 4% do 7.878; 4,5% do 9.191; 4,7% preko
- Rez = porez − W

### MT — Montana
- R: oporezivo = G − 15.750
- NR: oporezivo = G **+** W
- Fiksirano u kodu: 4,7% do 21.100; 5,9% preko
- Rez = porez − W

### NC — North Carolina (generička)
- (G − 12.750) × 4,25%
- Rez = porez − W

### ND — North Dakota
- R: oporezivo = G − 15.750 (federalni standardni odbitak)
- NR: oporezivo = G − W
- Marginalno: 0% do 55.975; 1,95% do 252.325; 2,5% preko
- Rez = porez − W

### NJ — New Jersey (generička + prag)
- G ≤ 10.000 → pun povraćaj
- Oporezivo = G − 1.000; ako je oporezivo < 10.000 → pun povraćaj (praktično: G < 11.000)
- Tablično: 0% do 10.000; 1,4% od 10.000 do 20.000 (base 0); 1,75% do 35.000 (base 280); 3,5% do 40.000; 5,525% do 75.000; 6,37% do 500.000; 8,97% do 1.000.000; 10,75% preko
- Rez = porez − W

### NY — New York
- Oporezivo = G − 9.000
- Fiksirano u kodu: 4% do 8.500; 4,5% do 11.700; 5,25% do 13.900; 5,5% do 80.650; 6% preko
- Kredit prema G: do 10.000 → 65; 10.001–20.000 → 50; 20.001–28.000 → 30; preko → 0
- Porez − kredit; ako je ≤ 0 → pun povraćaj
- Rez = porez posle kredita − W
- Lokalni NYC porez se ne računa, forma samo prikazuje napomenu

### OH — Ohio
- Oporezivo = G − 2.400
- Fiksirano u kodu: 0% do 26.050; 2,75% do 100.000; 3,5% preko
- Porez = porez iz razreda + 342 (dodaje se uvek)
- Rez = porez − W

### OR — Oregon
- R: oporezivo = G − 2.835 − izračunati federalni porez
- NR: oporezivo = G − izračunati federalni porez
- Marginalno: 4,25% do 4.400; 6,75% do 11.050; 8,75% do 125.000; 9,9% preko
- Porez − 256 (exemption kredit); ako je negativno → pun povraćaj
- Rez = porez posle kredita − W

### PA — Pennsylvania
- G × 3,07%, bez odbitka
- Rez = porez − W

### RI — Rhode Island
- R: oporezivo = G − 16.000
- NR: oporezivo = G − 5.100
- Fiksirano u kodu: 3,75% do 79.900; 4,75% do 181.650; 5,99% preko
- Rez = porez − W

### SC — South Carolina
- R: oporezivo = G − 15.750
- NR: oporezivo = G
- Fiksirano u kodu: 0% do 3.560; 3% do 17.830; 6,2% preko
- Rez = porez − W

### UT — Utah
- UT porez = G × 4,5% (bez odbitka)
- Početni kredit: R = 15.750 × 6%; NR = W × 6%
- Phaseout = max(0, (G − 18.213) × 1,3%)
- Kredit = max(0, početni kredit − phaseout)
- State porez = UT porez − kredit; ako je ≤ 0 → pun povraćaj
- Rez = state porez − W

### VA — Virginia
- R: oporezivo = G − 8.750 − 930
- NR: oporezivo = G − 930
- Tablično: 2% do 3.000; 3% do 5.000; 5% do 17.000; 5,75% preko
- Ako je G ≤ 15.060 (fiksirano u kodu): porez − 300, bez donje granice
- Rez = konačni porez − W

### VT — Vermont
- Oporezivo = G − 12.950
- Tablično: 0% do 3.825; 3,35% do 53.225; 6,6% do 123.525; 7,6% do 253.525; 8,75% preko
- Rez = porez − W

### WI — Wisconsin
- R: oporezivo = G − 14.260
- NR: oporezivo = G − 700
- Tablično: 3,5% do 14.680; 4,4% do 29.370; 5,3% do 323.290; 7,65% preko
- Rez = porez − W

## 4. Šta treba proveriti

**Verovatne greške u kodu**

1. **Idaho, obrnut znak.** `tax_diff = W − porez`, a prikaz svuda tretira negativno kao povraćaj. Kad je korisniku preplaćeno, UI piše "State Tax Owed", i obrnuto.
2. **Federal NR, prihod preko 197.300 se ne oporezuje.** Lista razreda se završava na 24% sa gornjom granicom, pa se ostatak prihoda preskače. Utiče i na AL, OR i MO za nerezidente.
3. **New Jersey, skok od 140 USD na 20.000.** Red 10.000–20.000 računa 1,4% od 10.000 (na vrhu daje 140), a sledeći red kreće od base 280. Base vrednosti odgovaraju obračunu 1,4% od nule.
4. **Ohio, 342 se dodaje svima.** I onima čije je oporezivo ispod 26.050, pa svako sa niskim prihodom ima porez 342.
5. **Kentucky, litica na 20.865.** Kredit pada sa 80% poreza na 0 u jednom koraku.
6. **AR, IA, VA: porez može biti negativan.** Kredit se oduzima bez donje granice, pa povraćaj može biti veći od W.
7. **NY kredit ima rupe.** Za G između 10.000 i 10.001 (i 20.000–20.001, 28.000–28.001) nijedan red ne odgovara, kredit je 0.

**Formule koje izgledaju neobično (namerno ili ne?)**

- MT nerezident: G **+** W, bez spuštanja na 0.
- IA: rezident odbija W, nerezident federalni standardni odbitak. ND radi obrnuto.
- MO nerezident: procenat se bira po iznosu federalnog poreza, ne po prihodu.
- OR: odbija se izračunati federalni porez, a breakdown ga zove "Federal withholding".
- UT nerezident: kredit je 6% od state withholdinga.
- GE nerezident: oporezivo je G − W.
- MD: lokalnih 2,25% se dodaje i nerezidentima; grana za R i NR je identična.

**Admin podešavanja koja kod ignoriše**

- Razredi: AL, HI, DE, MD, NY, SC, MT, OH, RI (fiksirani u metodama). MD u adminu ima redove 5,25–6,5% koji se nikad ne koriste.
- DE: odbitak, kredit i prag.
- KY: `personal_credit` 3.270 se ne koristi.
- Mrtav kod: `new_jersey_tax()` se nigde ne poziva.

**Pokrivenost**

- U listi su 43 države + DC. Nedostaju **IN, KS, MS, NE, NM, OK, WV**. `CLAUDE.md` tvrdi "svih 50 + DC" i navodi NC i kao custom i kao generičku.
- Bez provere izvora, po mom znanju: DC ima porez na dohodak, a Arizona flat stopu 2,5%, ne 4,4%. Vredi potvrditi pre objave.

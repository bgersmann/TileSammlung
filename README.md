# TileSammlung

Sammlung von HTML-SDK-Kacheln für die Kachel-Visualisierung (Design angelehnt an UnifiNet,
Farb- und Maßregeln nach dem WwxTileVisu-Design-Leitfaden).

## Module

### HausgeraeteKachel

Zeigt **ein** Haushaltsgerät (Waschmaschine, Trockner, Spülmaschine, Ofen, ...) als Kachel –
pro Gerät eine Instanz:

- **Läuft:** Zustand und voraussichtliches Ende in der Kopfzeile, Fortschrittsbalken mit
  Restzeit, Leistung und Verbrauch des Laufs, darunter die letzte Laufzeit.
- **Aus:** aktuelle Leistung in der Kopfzeile, letztes Ende, letzte Laufzeit, Verbrauch des
  letzten Laufs.

Alle Variablen sind optional und werden in der Instanzkonfiguration zugeordnet – nicht
konfigurierte Werte werden nicht angezeigt, dadurch passt die Kachel für ganz
unterschiedliche Geräte. Name (leer = Instanzname) und Icon sind frei wählbar.

Aktiv-Erkennung: Maßgeblich ist der **Rohwert der Zustandsvariable** – er zählt als „läuft",
wenn er in der Liste „Zustandswerte, die als 'läuft' gelten" steht (kommagetrennt, z. B.
`1, 2` für ein Profil mit 0=Aus/1=An/2=Läuft/3=Fertig, oder Texte bei String-Variablen).
Nur wenn keine Zustandsvariable oder keine Liste konfiguriert ist, gilt ein Fortschritt
zwischen 1 und 99 % als „läuft". Die Leistung wird nur angezeigt, nicht ausgewertet.

Restzeit: Variablen ohne Profil werden als Sekunden interpretiert und als Dauer formatiert;
Variablen mit Profil (z. B. "87 min") werden unverändert angezeigt.

Icons: beliebige Font-Awesome-Namen (light), z. B. `washing-machine`, `dryer-heat`,
`dishwasher`, `oven`.

Die Kachel passt sich der Größe an: bei kleinen Kacheln werden Detailzeilen automatisch
ausgeblendet (2x2 bis 6x4 getestet).

### IconRaster

Zeigt beliebige Variablen und Skripte als **Raster** (oben links nach unten rechts, Reihenfolge
per Drag & Drop in der Liste). Pro Eintrag ist wählbar, ob **Icon, Wert und/oder Name**
angezeigt werden; das Icon kommt aus der Liste, sonst vom Objekt, sonst ein Standard.

- **Bool-Variablen mit Aktion** werden per Tipp umgeschaltet (RequestAction) und im aktiven
  Zustand farblich hervorgehoben; Bool-Variablen ohne Aktion sind reine Anzeige.
- **Skripte** werden per Tipp gestartet (kurzes Aufleuchten als Rückmeldung).
- Alle anderen Variablen sind reine Anzeige.
- **Gruppen:** Aufeinanderfolgende Einträge mit gleichem Gruppennamen werden zu einer
  umrahmten Box mit Überschrift; dahinter läuft das Raster in derselben Zeile weiter.
- **Aktiv bei:** hebt die Zelle wertabhängig in der Akzentfarbe hervor (wie Bool auf an) –
  Rohwerte kommagetrennt oder Vergleiche (`>0`, `>=50`, `<10`, `!=0`, Texte). Leer = nur
  wahre Bool-Variablen. Die Farbe ist die Akzentfarbe der Visualisierung, nicht die der
  Variablen-Darstellung.

Das Raster passt Zellgröße und Schrift automatisch an die Kachelgröße an.

### WetterKachel

Wetterübersicht in einer Kachel: große Temperatur mit „Gefühlt …" darunter, UV-Index als
farbiger Chip (grün/gelb/orange/rot/violett nach Index), Wind mit gedrehtem Richtungspfeil,
Himmelsrichtung, Geschwindigkeit und optionaler Böe, Kennzahlen für Luftfeuchte, Taupunkt
und Luftdruck sowie der Regen von heute mit einem kleinen Stundengraphen.

Alle Variablen sind optional. Der Regen-Graph liest die Stundenmengen aus dem Archiv:
als Quelle eine **geloggte, kumulierte Regenmenge** (z. B. „Regenmenge Tag") angeben;
pro Stunde wird Max−Min gebildet (bei Zähler-Aggregation direkt die Menge), gecacht für
5 Minuten. Die Windrichtung erwartet Grad (0–360), der Pfeil zeigt die Strömungsrichtung.

### AutoKachel

Fahrzeugübersicht – eine Instanz pro Auto: Tank-/Akkustand als Balken (gelb ≤ 20 %,
rot ≤ 10 %), Reichweite und Kilometerstand als Kennzahlen, Verriegelung (Status-Punkt:
grün = verriegelt, gelb = offen; Vergleichstext einstellbar), Türen/Fenster/Kofferraum
als Zeilen, unten Parkadresse und letzte Aktualisierung. Alle Variablen optional –
passt damit auch für Autos mit wenigen Datenpunkten. Klick auf einen Wert öffnet die
Variable.

Optional zeigt die Kachel ein **Fahrzeugbild** (Medienobjekt) als Banner unter der
Kopfzeile; es wird nur beim Laden der Kachel übertragen, Live-Pushes bleiben schlank.

Zusätzlich optional: **Ladesteuerung** (Lademodus, Zielladen-Status, Phasenmodus ·
aktive Phasen als Zeilen, z. B. von einer Wattpilot-Wallbox) und ein **Wochen-Graph**
mit den gefahrenen km pro Tag der letzten 7 Tage aus dem Archiv der
Kilometerstand-Variable (Max−Min je Tag, 1 h gecacht).

### HundKachel

Haustier-Tracker (z. B. Tractive) – eine Instanz pro Tier: Status und „Unterwegs" in
der Kopfzeile (pulsierender gelber Punkt bei unterwegs), Akku als Balken, Signalton /
Signallicht / Live-Tracking als Schalter (nur Bool-Variablen mit Aktion; aktiv =
Akzentfarbe), Geschwindigkeit und Positionsgenauigkeit als Kennzahlen, Zeilen für
letzte Positionsmeldung, Schlafzeiten, Sensor und Höhe. Klick auf einen Wert öffnet
die Variable.

Optional ersetzt ein **Foto** (Medienobjekt) das Icon als runder Avatar mit
Status-Punkt; es wird nur beim Laden der Kachel übertragen.

**Gassi-Runden (optional):** eine geloggte String-Variable im Format
`27.11.2026 07:21-08:08 | 5,02 km | 48 min` liefert die letzten drei Runden als Zeilen
(Datum/Uhrzeit links, km · Minuten rechts) und einen Wochen-Graphen mit der
Gesamtstrecke pro Tag (aus dem Archiv, 10 min gecacht).

### HeizungKachel

Heizungsübersicht: Kessel/Vorlauf/Warmwasser als Kennzahlen, Außentemperatur in der
Kopfzeile, Betriebsart und Brennerstatus (pulsierender Punkt bei Brenner an), Zeilen
für Rücklauf, Sollwerte, Pumpe und Brennerstarts. **Neigung und Niveau** der Heizkurve
sind in der Kachel über +/- verstellbar (Grenzen/Schrittweite aus Darstellung bzw.
Profil, Variablen benötigen eine Aktion). Bei ausreichend Platz zeichnet die Kachel
die **Heizkurve** (Viessmann-Näherung über Raumsoll, Neigung, Niveau) mit dem
aktuellen Betriebspunkt aus Außentemperatur und Vorlauf-Ist; sie folgt den Steppern
sofort. Alle Variablen optional, Klick öffnet die jeweilige Variable.

### U5GStatus

Status eines UniFi **U5G Max**: Provider, aktive LTE-/5G-Bänder mit Bandbreite, Signalbalken
(RSRP, RSRQ, SNR) sowie Cell ID, Mast, Sektor, PCI und TAC. Klick auf einen Signalwert öffnet die
Variable. Als Quelle das Skript angeben, das den U5G ausliest (Elternobjekt der Variablen,
Zuordnung über deren Idents). Über den **SSH Client** (Nall-chan) liest die Kachel die aktiven
Bänder und 5G-Werte zusätzlich direkt. Bleiben neue Werte aus, wird sie als veraltet markiert.

Bei ausreichend Platz zeigt die Kachel den **Verlauf** von LTE und 5G aus dem Archiv (umschaltbar
RSRP/RSRQ/SNR, Standard 24 Stunden, 5 min gecacht, Variablen müssen geloggt sein). Zeiten ohne
5G-Verbindung bleiben als Lücke, dafür muss auch die Variable mit den 5G-Bändern geloggt sein.

### U5GBands

**Bandsteuerung** für den U5G Max über den SSH Client (`uiwwand-ctl`): Bänder antippen und
„Übernehmen". Der U5G vergisst die Auswahl beim Neustart und UniFi kann sie zurücksetzen –
die **Überwachung** vergleicht daher regelmäßig Soll und Ist (Standard: alle 2 Minuten) und
setzt die Bänder bei Abweichung neu; ist der U5G nicht erreichbar, folgt alle 30 Sekunden ein
neuer Versuch. „Alle freigeben" stellt die ursprüngliche Einstellung wieder her und schaltet
die Überwachung aus. Findet der U5G mit der Auswahl kein Netz, warnt die Kachel nur.

Beide U5G-Kacheln teilen sich `libs/U5GTile.php` und `libs/U5GBase.html`; ihre `tile.js`
enthält nur den jeweiligen Inhalt.

## Eigene Kacheln ergänzen

Neues Modulverzeichnis neben `HausgeraeteKachel` anlegen, `libs/TileHelper.php` einbinden
(`use TileHelper;`), `TileState()` und `TileFile()` implementieren und eine eigene
`tile.html` nach dem gleichen Muster erstellen.

## Changelog

### 15.12.2026

- Neu: U5GStatus und U5GBands (UniFi U5G Max).
- U5GStatus: Verlaufsgraph für RSRP, RSRQ und SNR.

### 13.12.2026

- Alle sechs Kacheln an den WwxTileVisu-Design-Leitfaden angepasst (ohne wwx.css/wwx.js):
  Kennzahlen-Beschriftung oben in kleinen Grossbuchstaben; Chips 22 px / Radius 6 / 11 px;
  Radius 6 an Zellen, Gruppen und Steppern; Schalter an = Akzent voll, aus = Akzent getoent
  (Toggle-Spur, Hund-Schalter, Raster-Zellen); Skript-Zellen im Raster bleiben neutral;
  Anzeige-Zustaende (Aktiv bei) OK-gruen getoent; Tank-/Akku-Balken im Normalbereich gruen;
  Verlaufs-Graphen in gedimmter Schriftfarbe; Stepper -/+ 30 px mit gleich hohem Akzent-Wert;
  Schrift auf Akzent aus der Visu (--on-accent-color); Rollenfarben als Variablen.
- TileHelper: Zustand wird nur noch an die Visualisierung gesendet, wenn er sich geaendert hat.

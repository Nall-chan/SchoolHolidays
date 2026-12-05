[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FSchoolHolidays%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/schulferien/30423)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FSchoolHolidays%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/v80-v81-q3-2025/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#10-lizenz)

# Schulferien <!-- omit in toc -->

Zeigt für ein Bundesland an, ob heute Schulferien sind, und nennt den Namen der Ferien.  

## Inhaltsverzeichnis <!-- omit in toc -->

- [1. Funktionsumfang](#1-funktionsumfang)
- [2. Voraussetzungen](#2-voraussetzungen)
- [3. Software-Installation](#3-software-installation)
- [4. Einrichten der Instanzen in Symcon](#4-einrichten-der-instanzen-in-symcon)
- [5. Statusvariablen](#5-statusvariablen)
- [6. Visualisierung](#6-visualisierung)
  - [Kachel Visualisierung](#kachel-visualisierung)
  - [WebFront Visualisierung](#webfront-visualisierung)
- [7. PHP-Befehlsreferenz](#7-php-befehlsreferenz)
- [8. Aktionen](#8-aktionen)
- [9. Anhang](#9-anhang)
  - [1. Changelog](#1-changelog)
  - [2. Spenden](#2-spenden)
- [10. Lizenz](#10-lizenz)

## 1. Funktionsumfang

- Liest den Ferienkalender des eingestellten Bundeslandes von [schulferien.eu](https://www.schulferien.eu).
- Zeigt an, ob heute Ferien sind, und nennt den Namen der Ferien.
- Der Kalender wird einmal täglich kurz nach Mitternacht abgerufen, außerdem beim Übernehmen der Konfiguration und über `SCHOOL_Update`.
- Schlägt ein Abruf fehl, behalten die Statusvariablen ihren Wert und der Abruf wird nach 15 Minuten wiederholt.

> [!NOTE]
> Als Ferien gelten alle Termine, die der Anbieter im Ferienkalender des Bundeslandes führt. Dazu gehören auch einzelne unterrichtsfreie Tage, in Niedersachsen z. B. der Freitag nach Himmelfahrt.

## 2. Voraussetzungen

- Symcon ab Version 8.1
- Internetzugriff des Symcon-Systems auf `www.schulferien.eu`

## 3. Software-Installation

Dieses Modul ist Bestandteil der [Schulferien Library](../README.md#3-software-installation).  

## 4. Einrichten der Instanzen in Symcon

Unter `Instanz hinzufügen` ist das Modul `Schulferien` unter dem Hersteller `(Kern)` bzw. über den Schnellfilter `Schulferien` zu finden.  

![Instanz hinzufügen](../imgs/create.png)

Anschließend das gewünschte Bundesland auswählen und übernehmen.  

![Konfiguration](imgs/config.png)

**Konfigurationsseite:**

| Eigenschaft                  | Name    | Typ     | Standardwert                                     | Beschreibung                                                                                           |
| :--------------------------- | :------ | :------ | :----------------------------------------------- | :----------------------------------------------------------------------------------------------------- |
| Bundesland                   | Region  | integer | 2                                                | Bundesland, dessen Ferien angezeigt werden (Werte siehe unten)                                         |
| Basis-URL von schulferien.eu | BaseURL | string  | `https://www.schulferien.eu/downloads/ical4.php` | Adresse des Kalender-Downloads. Nur ändern, wenn der Anbieter die Adresse ändert. Zulässig sind nur Adressen mit `http://` oder `https://`. |

**Werte der Eigenschaft `Region`:**

| Wert | Bundesland        | Wert | Bundesland             |
| :--- | :---------------- | :--- | :--------------------- |
| 1    | Bayern            | 9    | Mecklenburg-Vorpommern |
| 2    | Baden-Württemberg | 10   | Nordrhein-Westfalen    |
| 3    | Niedersachsen     | 11   | Rheinland-Pfalz        |
| 4    | Berlin            | 12   | Saarland               |
| 5    | Brandenburg       | 13   | Sachsen                |
| 6    | Bremen            | 14   | Sachsen-Anhalt         |
| 7    | Hamburg           | 15   | Schleswig-Holstein     |
| 8    | Hessen            | 16   | Thüringen              |

**Eigenschaften per Skript setzen:**

```php
IPS_SetProperty(12345, 'Region', 15); // Schleswig-Holstein
IPS_ApplyChanges(12345);
```

**Instanzstatus:**

| Status | Bedeutung                                                                                      |
| :----- | :--------------------------------------------------------------------------------------------- |
| 102    | Aktiv, der letzte Abruf war erfolgreich                                                        |
| 201    | Kalender konnte nicht geladen werden. Der Abruf wird alle 15 Minuten wiederholt.               |
| 202    | Ungültige URL. Es wird kein Kalender abgerufen, bis die Basis-URL korrigiert ist.              |

Die Schaltfläche `Aktualisieren` ruft den Kalender sofort ab.  

## 5. Statusvariablen

| Ident           | Name          | Typ     | Beschreibung                                                                                                        |
| :-------------- | :------------ | :------ | :------------------------------------------------------------------------------------------------------------------ |
| IsSchoolHoliday | Sind Ferien ? | boolean | `true`, wenn heute Ferien sind, angezeigt als „Ja“ bzw. „Nein“                                                      |
| SchoolHoliday   | Ferien        | string  | Name der aktuellen Ferien, wie ihn der Anbieter liefert (z. B. „Osterferien Niedersachsen 2026“), sonst „Keine Ferien“ |

Für Auswertungen in Skripten und Ereignissen die Variable „Sind Ferien ?“ verwenden. Der Text der Variable „Ferien“ stammt vom Anbieter und kann sich ändern.  

## 6. Visualisierung

### Kachel Visualisierung

![Kachel Visualisierung](imgs/tile_list.png)

Das Bild zeigt die maximierte Instanz mit beiden Statusvariablen. Beide Variablen sind reine Anzeigen und lassen sich nicht bedienen.

### WebFront Visualisierung

![WebFront Visualisierung](imgs/webfront.png)

## 7. PHP-Befehlsreferenz

```php
bool SCHOOL_Update(integer $InstanzID);
```

Ruft den Ferienkalender sofort ab und aktualisiert die Statusvariablen.

- `$InstanzID`: ID der Schulferien-Instanz.
- Rückgabe: `true`, wenn der Kalender geladen und ausgewertet wurde. Bei `false` wird die Ursache als Fehlermeldung ausgegeben (Kalender konnte nicht geladen werden, ungültige URL); die Statusvariablen behalten dann ihren Wert.
- Ob heute Ferien sind, steht nicht im Rückgabewert, sondern in der Statusvariable „Sind Ferien ?“.

**Beispiel:**

```php
if (SCHOOL_Update(12345)) {
    if (GetValue(IPS_GetObjectIDByIdent('IsSchoolHoliday', 12345))) {
        echo 'Heute sind Ferien.';
    }
}
```

## 8. Aktionen

**Grundsätzlich können alle bedienbaren Statusvariablen als Ziel einer [`Aktion`](https://www.symcon.de/service/dokumentation/konzepte/automationen/ablaufplaene/aktionen/) mit `Auf Wert schalten` angesteuert werden, so dass hier keine speziellen Aktionen benutzt werden müssen.**

Dieses Modul hat keine bedienbaren Statusvariablen und keine eigenen Aktionen.

## 9. Anhang

### 1. Changelog

[Changelog der Library](../README.md#2-changelog)

### 2. Spenden

Schenkungen als Unterstützung für den Autor werden hier akzeptiert:  

PayPal:  
[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](https://paypal.me/Nall4chan)  

Wunschliste:  
[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](https://www.amazon.de/hz/wishlist/ls/YU4AI9AQT9F?ref_=wl_share)  

## 10. Lizenz

[Custom NC-SA](../LICENSE)  

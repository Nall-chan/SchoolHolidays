[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FSchoolHolidays%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/schulferien/30423)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FSchoolHolidays%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/v80-v81-q3-2025/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#6-lizenz)
[![Check Style](https://github.com/Nall-chan/SchoolHolidays/workflows/Check%20Style/badge.svg)](https://github.com/Nall-chan/SchoolHolidays/actions)
[![Run Tests](https://github.com/Nall-chan/SchoolHolidays/workflows/Run%20Tests/badge.svg)](https://github.com/Nall-chan/SchoolHolidays/actions)  
[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](#3-spenden)
[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](#3-spenden)  

# Schulferien <!-- omit in toc -->

Symcon-Library, die anzeigt, ob in einem deutschen Bundesland Schulferien sind und wann die nächsten beginnen.  

## Inhaltsverzeichnis <!-- omit in toc -->

- [1. Funktionsumfang](#1-funktionsumfang)
- [2. Voraussetzungen](#2-voraussetzungen)
- [3. Software-Installation](#3-software-installation)
- [4. Enthaltene Module](#4-enthaltene-module)
  - [Schulferien](#schulferien)
- [5. Anhang](#5-anhang)
  - [1. GUID der Module](#1-guid-der-module)
  - [2. Changelog](#2-changelog)
  - [3. Spenden](#3-spenden)
- [6. Lizenz](#6-lizenz)

## 1. Funktionsumfang

- Liest den Ferienkalender eines Bundeslandes von [schulferien.eu](https://www.schulferien.eu).
- Zeigt an, ob heute und ob morgen Ferien sind und wie die Ferien heißen.
- Nennt das Ferienende, die nächsten Ferien mit ihrem Beginn und die Tage bis dahin.
- Der Kalender wird einmal täglich kurz nach Mitternacht abgerufen.

Die Library ist eine Umsetzung des Schulferien-Skripts von kronos aus dem Symcon-Forum: [Schulferien](https://www.symcon.de/forum/threads/20398-Schulferien).  

## 2. Voraussetzungen

- Symcon ab Version 8.1
- Internetzugriff des Symcon-Systems auf `www.schulferien.eu`

## 3. Software-Installation

Über den Module Store in Symcon die Library `Schulferien` hinzufügen.  

![Module Store](imgs/install.png)

## 4. Enthaltene Module

### [Schulferien](Schulferien/)

Zeigt für ein Bundesland an, ob heute oder morgen Schulferien sind, wann sie enden und wann die nächsten Ferien beginnen.  

## 5. Anhang

### 1. GUID der Module

| Modul       | Typ   | GUID                                   |
| :---------- | :---- | :------------------------------------- |
| Schulferien | Gerät | {3B2628A3-AA47-431F-BF65-074C7002174B} |

### 2. Changelog

**Version 3.10:**  

> [!IMPORTANT]
>
> - Der Kalender wird nur noch einmal täglich kurz nach Mitternacht abgerufen (bisher alle 15 Minuten). Nach einem fehlgeschlagenen Abruf folgt der nächste Versuch nach 15 Minuten.
> - Als Basis-URL sind nur noch Adressen mit `http://` oder `https://` zulässig.
> - Das Modul ist jetzt eine Geräte-Instanz. Bestehende Instanzen stehen im Objektbaum nicht mehr unter „Kern Instanzen“, sondern dort, wo sie angelegt wurden, in der Regel in der obersten Ebene. Von dort lassen sie sich in jede Kategorie verschieben und in der Visualisierung anzeigen. Unter `Instanz hinzufügen` steht das Modul jetzt beim Hersteller `schulferien.eu`.

**Neue Statusvariablen:**  

- Schulferien: „Ferienende“, „Tage bis Ferienende“, „Morgen Ferien ?“, „Nächste Ferien“, „Ferienbeginn“ und „Tage bis Ferienbeginn“. Sie werden beim Update auch bei bestehenden Instanzen angelegt.  

**Geändertes Verhalten:**  

- Ist der Anbieter nicht erreichbar, werden die Statusvariablen aus den zuletzt geladenen Terminen berechnet.  
- Der Instanzstatus zeigt an, wenn der Kalender nicht geladen werden konnte oder die Basis-URL ungültig ist.  
- Konfigurationsformular, Statusvariablen neuer Instanzen und Meldungen sind auf nicht deutschen Systemen englisch. Bestehende Variablen behalten ihren Namen.  
- Einstellungen sehr alter Versionen (Adresse von schulferien.org) werden beim Update übernommen.  

**Fehlerbehebungen:**  

- Am ersten Schultag nach den Ferien wurden noch Ferien angezeigt.  

**Version 3.02:**  

- Version für Symcon 8.1  

**Version 3.01:**  

- BugFix für die 'Sind Ferien ?' Variable  

**Version 3.0:**  

- Update für Symcon 5  

**Version 2.01:**  

- Fix: Timer in Create verschoben  

**Version 2.00:**  

- Anbieterwechsel auf schulferien.eu (Einstellung Bundesland muss neu übernommen werden!)  

**Version 1.01:**  

- Update Doku  

**Version 1.0:**  

- Erstes Release  

### 3. Spenden

Schenkungen als Unterstützung für den Autor werden hier akzeptiert:  

PayPal:  
[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](https://paypal.me/Nall4chan)  

Wunschliste:  
[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](https://www.amazon.de/hz/wishlist/ls/YU4AI9AQT9F?ref_=wl_share)  

**Danksagung:**  
An kronos aus dem Symcon-Forum für das Original-Skript.  

## 6. Lizenz

[Custom NC-SA](LICENSE)  

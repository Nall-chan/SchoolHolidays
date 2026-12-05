<?php

declare(strict_types=1);

/**
 * @addtogroup schulferien
 * @{
 *
 * @file          HolidayCalendar.php
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       3.10
 */

namespace SchoolHolidays;

/**
 * HolidayCalendar liest die Ferientermine aus einem iCal-Kalender (RFC 5545) von schulferien.eu.
 * Die Klasse hat keine Abhängigkeit zu Symcon.
 */
class HolidayCalendar
{
    /**
     * Schlüssel eines Termins: Name der Ferien.
     */
    public const Name = 'Name';

    /**
     * Schlüssel eines Termins: erster Ferientag im Format JJJJMMTT.
     */
    public const Start = 'Start';

    /**
     * Schlüssel eines Termins: erster Tag nach den Ferien im Format JJJJMMTT (DTEND ist bei Ganztagsterminen exklusiv).
     */
    public const End = 'End';

    /**
     * Prüft, ob die Daten ein iCal-Kalender sind (und z. B. keine Fehlerseite des Anbieters).
     *
     * @param string $Data Die geladenen Daten.
     *
     * @return bool True, wenn es ein Kalender ist.
     */
    public static function IsCalendar(string $Data): bool
    {
        return stripos($Data, 'BEGIN:VCALENDAR') !== false;
    }

    /**
     * Liest alle Termine (VEVENT) aus einem iCal-Kalender.
     *
     * @param string $Data Der Kalender als Text.
     *
     * @return array<int, array{Name: string, Start: string, End: string}> Die Termine, Ende jeweils exklusiv.
     */
    public static function Parse(string $Data): array
    {
        // Umgebrochene Zeilen (Folgezeile beginnt mit Leerzeichen oder Tab) wieder zusammenfügen
        $Data = preg_replace('/\r?\n[ \t]/', '', $Data);
        $Events = [];
        $Event = null;
        foreach (preg_split('/\r?\n/', $Data) as $Line) {
            $Line = rtrim($Line);
            if (strcasecmp($Line, 'BEGIN:VEVENT') == 0) {
                $Event = [];
                continue;
            }
            if (strcasecmp($Line, 'END:VEVENT') == 0) {
                if (isset($Event[self::Name], $Event[self::Start])) {
                    if (!isset($Event[self::End]) || ($Event[self::End] <= $Event[self::Start])) {
                        // Ohne (gültiges) Ende dauert ein Ganztagstermin einen Tag
                        $Event[self::End] = self::NextDay($Event[self::Start]);
                    }
                    $Events[] = [
                        self::Name  => $Event[self::Name],
                        self::Start => $Event[self::Start],
                        self::End   => $Event[self::End]
                    ];
                }
                $Event = null;
                continue;
            }
            $Pos = strpos($Line, ':');
            if (($Event === null) || ($Pos === false)) {
                continue;
            }
            // Name der Eigenschaft ohne Parameter, z. B. DTSTART;VALUE=DATE
            $Property = strtoupper(explode(';', substr($Line, 0, $Pos))[0]);
            $Value = substr($Line, $Pos + 1);
            switch ($Property) {
                case 'SUMMARY':
                    $Event[self::Name] = trim(self::Unescape($Value));
                    break;
                case 'DTSTART':
                case 'DTEND':
                    if (preg_match('/^(\d{8})/', trim($Value), $Match)) {
                        $Event[$Property == 'DTSTART' ? self::Start : self::End] = $Match[1];
                    }
                    break;
            }
        }
        return $Events;
    }

    /**
     * Sucht die Ferien, in denen ein Tag liegt.
     *
     * @param array<int, array{Name: string, Start: string, End: string}> $Events Die Termine aus Parse().
     * @param string                                                      $Day    Der Tag im Format JJJJMMTT.
     *
     * @return string Name der Ferien oder ein leerer String, wenn der Tag kein Ferientag ist.
     */
    public static function Find(array $Events, string $Day): string
    {
        $Name = '';
        foreach ($Events as $Event) {
            // Feste Länge und nur Ziffern, der Vergleich als Zeichenkette ist deshalb eindeutig
            if ((strcmp($Day, $Event[self::Start]) >= 0) && (strcmp($Day, $Event[self::End]) < 0)) {
                $Name = $Event[self::Name];
            }
        }
        return $Name;
    }

    /**
     * Liefert den Folgetag.
     *
     * @param string $Day Der Tag im Format JJJJMMTT.
     *
     * @return string Der Folgetag im Format JJJJMMTT.
     */
    private static function NextDay(string $Day): string
    {
        $Date = \DateTimeImmutable::createFromFormat('!Ymd', $Day);
        return ($Date === false) ? $Day : $Date->modify('+1 day')->format('Ymd');
    }

    /**
     * Entfernt die Maskierung eines iCal-Textwertes.
     *
     * @param string $Value Der maskierte Text.
     *
     * @return string Der Text.
     */
    private static function Unescape(string $Value): string
    {
        return strtr($Value, ['\\\\' => '\\', '\\,' => ',', '\\;' => ';', '\\n' => ' ', '\\N' => ' ']);
    }
}

/* @} */

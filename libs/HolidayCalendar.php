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
     * Schlüssel der Auswertung: Name der heutigen Ferien oder ein leerer String.
     */
    public const Holiday = 'Holiday';

    /**
     * Schlüssel der Auswertung: true, wenn morgen Ferien sind.
     */
    public const Tomorrow = 'Tomorrow';

    /**
     * Schlüssel der Auswertung: Name der nächsten Ferien oder ein leerer String.
     */
    public const Next = 'Next';

    /**
     * Schlüssel der Auswertung: erster Tag der nächsten Ferien (JJJJMMTT) oder ein leerer String.
     */
    public const NextStart = 'NextStart';

    /**
     * Schlüssel der Auswertung: Tage bis zum ersten Tag der nächsten Ferien, 0 solange Ferien sind.
     */
    public const DaysUntilStart = 'DaysUntilStart';

    /**
     * Schlüssel der Auswertung: letzter Tag der laufenden, sonst der nächsten Ferien (JJJJMMTT) oder ein leerer String.
     */
    public const LastDay = 'LastDay';

    /**
     * Schlüssel der Auswertung: verbleibende Ferientage einschließlich heute, 0 außerhalb der Ferien.
     */
    public const DaysUntilEnd = 'DaysUntilEnd';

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
                    if (!mb_check_encoding($Event[self::Name], 'UTF-8')) {
                        // Statusvariablen und der Zwischenspeicher brauchen gültiges UTF-8
                        $Event[self::Name] = mb_convert_encoding($Event[self::Name], 'UTF-8', 'ISO-8859-1');
                    }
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
     * Wertet die Termine für einen Tag aus.
     * Direkt aneinander anschließende Termine gelten als zusammenhängende Ferien.
     *
     * @param array<int, array{Name: string, Start: string, End: string}> $Events Die Termine aus Parse().
     * @param string                                                      $Today  Der Tag im Format JJJJMMTT.
     *
     * @return array{Holiday: string, Tomorrow: bool, Next: string, NextStart: string, DaysUntilStart: int, LastDay: string, DaysUntilEnd: int}
     */
    public static function Evaluate(array $Events, string $Today): array
    {
        $Holiday = self::Find($Events, $Today);
        // Ende (exklusiv) der laufenden Ferien
        $End = '';
        if ($Holiday != '') {
            $End = self::ChainEnd($Events, self::NextDay($Today));
        }
        // Nächste Ferien: frühester Beginn nach heute, der nicht zu den laufenden Ferien gehört
        $Next = null;
        foreach ($Events as $Event) {
            if (strcmp($Event[self::Start], ($End != '') ? $End : $Today) <= 0) {
                continue;
            }
            if (($Next === null) || (strcmp($Event[self::Start], $Next[self::Start]) < 0)) {
                $Next = $Event;
            }
        }
        if (($End == '') && ($Next !== null)) {
            $End = self::ChainEnd($Events, $Next[self::End]);
        }
        $LastDay = ($End == '') ? '' : self::AddDays($End, -1);
        return [
            self::Holiday        => $Holiday,
            self::Tomorrow       => self::Find($Events, self::NextDay($Today)) != '',
            self::Next           => ($Next === null) ? '' : $Next[self::Name],
            self::NextStart      => ($Next === null) ? '' : $Next[self::Start],
            // Solange Ferien sind, steht der Zähler bis zum Ferienbeginn auf 0
            self::DaysUntilStart => (($Next === null) || ($Holiday != '')) ? 0 : self::DaysBetween($Today, $Next[self::Start]),
            self::LastDay        => $LastDay,
            // Verbleibende Ferientage einschließlich heute, außerhalb der Ferien 0
            self::DaysUntilEnd   => (($LastDay == '') || ($Holiday == '')) ? 0 : self::DaysBetween($Today, $LastDay) + 1
        ];
    }

    /**
     * Verlängert ein Ende (exklusiv) um alle Termine, die sich überschneiden oder direkt anschließen.
     *
     * @param array<int, array{Name: string, Start: string, End: string}> $Events Die Termine aus Parse().
     * @param string                                                      $End    Erster Tag nach den Ferien (JJJJMMTT).
     *
     * @return string Erster Tag nach den zusammenhängenden Ferien (JJJJMMTT).
     */
    private static function ChainEnd(array $Events, string $End): string
    {
        do {
            $Extended = false;
            foreach ($Events as $Event) {
                if ((strcmp($Event[self::Start], $End) <= 0) && (strcmp($Event[self::End], $End) > 0)) {
                    $End = $Event[self::End];
                    $Extended = true;
                }
            }
        } while ($Extended);
        return $End;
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
        return self::AddDays($Day, 1);
    }

    /**
     * Verschiebt einen Tag um eine Anzahl Tage.
     *
     * @param string $Day  Der Tag im Format JJJJMMTT.
     * @param int    $Days Anzahl der Tage, negativ für die Vergangenheit.
     *
     * @return string Der verschobene Tag im Format JJJJMMTT.
     */
    private static function AddDays(string $Day, int $Days): string
    {
        $Date = \DateTimeImmutable::createFromFormat('!Ymd', $Day, new \DateTimeZone('UTC'));
        return ($Date === false) ? $Day : $Date->modify(sprintf('%+d days', $Days))->format('Ymd');
    }

    /**
     * Anzahl der Tage zwischen zwei Tagen.
     *
     * @param string $From Der frühere Tag im Format JJJJMMTT.
     * @param string $To   Der spätere Tag im Format JJJJMMTT.
     *
     * @return int Anzahl der Tage, 0 bei ungültigen Angaben.
     */
    private static function DaysBetween(string $From, string $To): int
    {
        $Zone = new \DateTimeZone('UTC');
        $Start = \DateTimeImmutable::createFromFormat('!Ymd', $From, $Zone);
        $End = \DateTimeImmutable::createFromFormat('!Ymd', $To, $Zone);
        if (($Start === false) || ($End === false)) {
            return 0;
        }
        return (int) $Start->diff($End)->format('%r%a');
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

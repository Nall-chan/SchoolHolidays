<?php

declare(strict_types=1);

require_once __DIR__ . '/../libs/HolidayCalendar.php';

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SchoolHolidays\HolidayCalendar;

/**
 * Prüft den iCal-Parser mit echten Kalendern von schulferien.eu (Niedersachsen, abgerufen am 05.12.2026).
 */
class HolidayCalendarTest extends TestCase
{
    public function testParseRealCalendar(): void
    {
        $Events = HolidayCalendar::Parse($this->fixture('niedersachsen-2026.ics'));
        $this->assertNotEmpty($Events);
        $this->assertSame(
            [
                HolidayCalendar::Name  => 'Winterferien / Halbjahresferien Niedersachsen 2026',
                HolidayCalendar::Start => '20260202',
                HolidayCalendar::End   => '20260204'
            ],
            $Events[0]
        );
        foreach ($Events as $Event) {
            $this->assertMatchesRegularExpression('/^\d{8}$/', $Event[HolidayCalendar::Start]);
            $this->assertMatchesRegularExpression('/^\d{8}$/', $Event[HolidayCalendar::End]);
            $this->assertGreaterThan($Event[HolidayCalendar::Start], $Event[HolidayCalendar::End]);
            $this->assertNotSame('', $Event[HolidayCalendar::Name]);
            $this->assertTrue(mb_check_encoding($Event[HolidayCalendar::Name], 'UTF-8'));
        }
    }

    /**
     * Ferien in Niedersachsen 2026: Winter 02.–03.02., Ostern 23.03.–07.04., Herbst 12.–24.10., Weihnachten ab 23.12.
     */
    public static function Days(): array
    {
        return [
            'Tag vor den Winterferien'      => ['20260201', ''],
            'erster Tag der Winterferien'   => ['20260202', 'Winterferien / Halbjahresferien Niedersachsen 2026'],
            'letzter Tag der Winterferien'  => ['20260203', 'Winterferien / Halbjahresferien Niedersachsen 2026'],
            'erster Schultag nach Winter'   => ['20260204', ''],
            'letzter Tag der Osterferien'   => ['20260407', 'Osterferien Niedersachsen 2026'],
            'erster Schultag nach Ostern'   => ['20260408', ''],
            'letzter Tag der Herbstferien'  => ['20261024', 'Herbstferien Niedersachsen 2026'],
            'erster Tag nach Herbstferien'  => ['20261025', ''],
            'Weihnachtsferien im Dezember'  => ['20261231', 'Weihnachtsferien Niedersachsen 2026/2027'],
            'Weihnachtsferien im Folgejahr' => ['20270109', 'Weihnachtsferien Niedersachsen 2026/2027'],
            'erster Tag nach Weihnachten'   => ['20270110', '']
        ];
    }

    #[DataProvider('Days')]
    public function testFind(string $Day, string $Expected): void
    {
        $Events = HolidayCalendar::Parse($this->fixture('niedersachsen-2026.ics'));
        $this->assertSame($Expected, HolidayCalendar::Find($Events, $Day));
    }

    /**
     * Im Januar stehen die laufenden Weihnachtsferien nur im Kalender des Vorjahres.
     */
    public function testChristmasHolidaysFromPreviousYear(): void
    {
        $ThisYear = HolidayCalendar::Parse($this->fixture('niedersachsen-2026.ics'));
        $LastYear = HolidayCalendar::Parse($this->fixture('niedersachsen-2025.ics'));
        $this->assertSame('', HolidayCalendar::Find($ThisYear, '20260102'));
        $this->assertSame('Weihnachtsferien Niedersachsen 2025', HolidayCalendar::Find(array_merge($LastYear, $ThisYear), '20260102'));
        $this->assertSame('', HolidayCalendar::Find(array_merge($LastYear, $ThisYear), '20260106'));
    }

    public function testFoldedLinesAndOtherNotations(): void
    {
        $Calendar = implode("\r\n", [
            'BEGIN:VCALENDAR',
            'SUMMARY:gehört zu keinem Termin',
            'BEGIN:VEVENT',
            'DTEND;VALUE=DATE:20260110',
            'UID:1',
            'DTSTART;VALUE=DATE:20260105',
            'SUMMARY:Ferien\, die sehr lange ',
            ' Namen haben',
            'END:VEVENT',
            'BEGIN:VEVENT',
            'SUMMARY:Ein Tag ohne Ende',
            'DTSTART:20260301T000000Z',
            'END:VEVENT',
            'BEGIN:VEVENT',
            'SUMMARY:Ohne Beginn',
            'END:VEVENT',
            'END:VCALENDAR',
            ''
        ]);
        $this->assertSame(
            [
                [HolidayCalendar::Name => 'Ferien, die sehr lange Namen haben', HolidayCalendar::Start => '20260105', HolidayCalendar::End => '20260110'],
                [HolidayCalendar::Name => 'Ein Tag ohne Ende', HolidayCalendar::Start => '20260301', HolidayCalendar::End => '20260302']
            ],
            HolidayCalendar::Parse($Calendar)
        );
        // Zeilenende nur LF
        $this->assertCount(2, HolidayCalendar::Parse(str_replace("\r\n", "\n", $Calendar)));
    }

    public function testIsCalendar(): void
    {
        $this->assertTrue(HolidayCalendar::IsCalendar($this->fixture('niedersachsen-2026.ics')));
        $this->assertFalse(HolidayCalendar::IsCalendar('<html><body>Error</body></html>'));
        $this->assertFalse(HolidayCalendar::IsCalendar(''));
        $this->assertSame([], HolidayCalendar::Parse('<html><body>Error</body></html>'));
    }

    private function fixture(string $Name): string
    {
        return file_get_contents(__DIR__ . '/fixtures/' . $Name);
    }
}

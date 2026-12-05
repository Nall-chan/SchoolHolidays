<?php

declare(strict_types=1);

include_once __DIR__ . '/stubs/autoload.php';

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Ersetzt in den Tests die Stream-Wrapper für http und https und liefert die Kalender aus tests/fixtures.
 */
class FakeCalendarServer
{
    /**
     * @var string[] Alle abgerufenen Adressen.
     */
    public static array $Requests = [];

    /**
     * @var bool False simuliert einen nicht erreichbaren Anbieter.
     */
    public static bool $Available = true;

    /**
     * @var resource|null Kontext des Aufrufs, wird von PHP gesetzt.
     */
    public $context;

    private string $Data = '';

    private int $Position = 0;

    public function stream_open(string $Path): bool
    {
        self::$Requests[] = $Path;
        if (!self::$Available) {
            return false;
        }
        parse_str((string) parse_url($Path, PHP_URL_QUERY), $Query);
        $File = __DIR__ . '/fixtures/niedersachsen-' . (((int) ($Query['year'] ?? 0) % 2 == 0) ? '2026' : '2025') . '.ics';
        $this->Data = str_contains($Path, 'errorpage') ? '<html><body>Error</body></html>' : file_get_contents($File);
        return true;
    }

    public function stream_read(int $Count): string
    {
        $Chunk = substr($this->Data, $this->Position, $Count);
        $this->Position += strlen($Chunk);
        return $Chunk;
    }

    public function stream_eof(): bool
    {
        return $this->Position >= strlen($this->Data);
    }

    public function stream_stat(): array
    {
        return [];
    }
}

/**
 * Prüft das Modul als Instanz in den Symcon-Stubs. Der Kalender kommt dabei aus tests/fixtures, nie vom Anbieter.
 */
class ModuleTest extends TestCase
{
    private const ModuleID = '{3B2628A3-AA47-431F-BF65-074C7002174B}';

    private const DefaultURL = 'https://www.schulferien.eu/downloads/ical4.php';

    /**
     * Ungültige Adresse: damit legt ApplyChanges die Variablen an, ohne den Kalender zu laden.
     */
    private const InvalidURL = 'C:\\calendar.ics';

    /**
     * Die Stubs rufen ApplyChanges schon in IPS_CreateInstance auf. Damit kein Test den Anbieter abruft,
     * liefert ein eigener Stream-Wrapper für http und https die Kalender aus tests/fixtures.
     */
    public function setUp(): void
    {
        FakeCalendarServer::$Requests = [];
        FakeCalendarServer::$Available = true;
        foreach (['http', 'https'] as $Protocol) {
            stream_wrapper_unregister($Protocol);
            stream_wrapper_register($Protocol, FakeCalendarServer::class);
        }
        IPS\Kernel::reset();
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/../library.json');
        parent::setUp();
    }

    public function tearDown(): void
    {
        foreach (['http', 'https'] as $Protocol) {
            stream_wrapper_restore($Protocol);
        }
        parent::tearDown();
    }

    public function testUpdate(): void
    {
        $Iid = IPS_CreateInstance(self::ModuleID);
        $Intf = IPS\InstanceManager::getInstanceInterface($Iid);
        IPS_SetConfiguration($Iid, json_encode(['Region' => 3]));
        IPS_ApplyChanges($Iid);
        FakeCalendarServer::$Requests = [];
        $this->assertTrue($Intf->Update());
        $this->assertSame(102, IPS_GetInstance($Iid)['InstanceStatus']);
        // Abgerufen wird das laufende Jahr, im Januar zusätzlich das Vorjahr
        $Year = (int) date('Y');
        $Expected = [self::DefaultURL . '?land=3&type=1&year=' . $Year];
        if ((int) date('n') == 1) {
            array_unshift($Expected, self::DefaultURL . '?land=3&type=1&year=' . ($Year - 1));
        }
        $this->assertSame($Expected, FakeCalendarServer::$Requests);
        // Die Kalender aus tests/fixtures enden mit den Weihnachtsferien 2026/2027
        $Holiday = SchoolHolidays\HolidayCalendar::Find(
            SchoolHolidays\HolidayCalendar::Parse(file_get_contents(__DIR__ . '/fixtures/niedersachsen-2026.ics')),
            date('Ymd')
        );
        $this->assertSame($Holiday != '', GetValue(IPS_GetObjectIDByIdent('IsSchoolHoliday', $Iid)));
        $this->assertSame(
            ($Holiday != '') ? $Holiday : $Intf->Translate('No school holidays'),
            GetValue(IPS_GetObjectIDByIdent('SchoolHoliday', $Iid))
        );
    }

    /**
     * Die Variablen entsprechen der Auswertung der geladenen Termine; Datumswerte sind Mitternacht in Ortszeit.
     */
    public function testUpdateSetsAllVariables(): void
    {
        $Iid = IPS_CreateInstance(self::ModuleID);
        $Events = SchoolHolidays\HolidayCalendar::Parse(file_get_contents(__DIR__ . '/fixtures/niedersachsen-2026.ics'));
        $State = SchoolHolidays\HolidayCalendar::Evaluate($Events, date('Ymd'));
        if ($State['Next'] == '') {
            // Ohne kommende Ferien lädt das Modul zusätzlich das Folgejahr (der Testserver liefert dafür 2025)
            $this->assertCount(((int) date('n') == 1) ? 3 : 2, FakeCalendarServer::$Requests);
            return;
        }
        $Timestamp = fn (string $Day): int => ($Day == '') ? 0 : mktime(0, 0, 0, (int) substr($Day, 4, 2), (int) substr($Day, 6, 2), (int) substr($Day, 0, 4));
        $Expected = [
            'IsSchoolHolidayTomorrow' => $State['Tomorrow'],
            'NextSchoolHoliday'       => $State['Next'],
            'SchoolHolidayStart'      => $Timestamp($State['NextStart']),
            'DaysUntilStart'          => $State['DaysUntilStart'],
            'SchoolHolidayEnd'        => $Timestamp($State['LastDay']),
            'DaysUntilEnd'            => $State['DaysUntilEnd']
        ];
        foreach ($Expected as $Ident => $Value) {
            $this->assertSame($Value, GetValue(IPS_GetObjectIDByIdent($Ident, $Iid)), $Ident);
        }
    }

    /**
     * Ohne erreichbaren Anbieter rechnet das Modul mit den zuletzt geladenen Terminen weiter,
     * aber nur, solange Bundesland und Adresse dieselben sind.
     */
    public function testCacheIsUsedOnLoadError(): void
    {
        $Iid = IPS_CreateInstance(self::ModuleID);
        $Intf = IPS\InstanceManager::getInstanceInterface($Iid);
        $Cache = json_decode($Intf->GetPersistence()['attributes']['Calendar'], true);
        $this->assertNotEmpty($Cache['Events']);
        $Message = $Intf->Translate('Calendar could not be loaded.') . PHP_EOL;
        $this->expectOutputString($Message . $Message);
        FakeCalendarServer::$Available = false;
        // Jede Auswertung schreibt eine Debug-Meldung STATE
        $Evaluations = fn (): int => count(array_filter(IPS\DebugServer::getDebugMessages($Iid), fn (array $Debug): bool => $Debug['Message'] == 'STATE'));
        $Before = $Evaluations();
        $this->assertFalse($Intf->Update());
        $this->assertSame(201, IPS_GetInstance($Iid)['InstanceStatus']);
        $this->assertSame($Before + 1, $Evaluations());
        // Anderes Bundesland: Der Zwischenspeicher passt nicht mehr, es wird nichts ausgewertet
        IPS_SetConfiguration($Iid, json_encode(['Region' => 7]));
        IPS_ApplyChanges($Iid);
        $this->assertSame(201, IPS_GetInstance($Iid)['InstanceStatus']);
        $this->assertSame($Before + 1, $Evaluations());
    }

    /**
     * Liefert der Anbieter statt eines Kalenders z. B. eine Fehlerseite, ist das ein Ladefehler.
     */
    public function testNoCalendarReceived(): void
    {
        $Iid = IPS_CreateInstance(self::ModuleID);
        $Intf = IPS\InstanceManager::getInstanceInterface($Iid);
        $this->expectOutputString($Intf->Translate('Calendar could not be loaded.') . PHP_EOL);
        IPS_SetConfiguration($Iid, json_encode(['BaseURL' => 'https://example.com/errorpage']));
        IPS_ApplyChanges($Iid);
        $this->assertSame(201, IPS_GetInstance($Iid)['InstanceStatus']);
    }

    public static function InvalidURLs(): array
    {
        return [
            'leer'           => [''],
            'lokaler Pfad'   => [self::InvalidURL],
            'file-Schema'    => ['file:///C:/calendar.ics'],
            'ftp-Schema'     => ['ftp://example.com/ical4.php'],
            'php-Wrapper'    => ['php://filter/resource=calendar.ics'],
            'ohne Schema'    => ['www.schulferien.eu/downloads/ical4.php']
        ];
    }

    #[DataProvider('InvalidURLs')]
    public function testInvalidURL(string $URL): void
    {
        $Iid = $this->createInstance($URL);
        $this->assertSame(202, IPS_GetInstance($Iid)['InstanceStatus']);
        $Intf = IPS\InstanceManager::getInstanceInterface($Iid);
        $this->expectOutputString($Intf->Translate('Invalid URL.') . PHP_EOL);
        $this->assertFalse($Intf->Update());
    }

    /**
     * Anbieter nicht erreichbar: Der Fehler wird gemeldet, der Status gesetzt und die Werte bleiben erhalten.
     */
    public function testLoadError(): void
    {
        $Iid = IPS_CreateInstance(self::ModuleID);
        $Intf = IPS\InstanceManager::getInstanceInterface($Iid);
        $Vid = IPS_GetObjectIDByIdent('SchoolHoliday', $Iid);
        $Before = GetValue($Vid);
        $this->assertNotSame('', $Before);
        FakeCalendarServer::$Available = false;
        $this->expectOutputString($Intf->Translate('Calendar could not be loaded.') . PHP_EOL);
        $this->assertFalse($Intf->Update());
        $this->assertSame(201, IPS_GetInstance($Iid)['InstanceStatus']);
        $this->assertSame($Before, GetValue($Vid));
        // Der nächste erfolgreiche Abruf setzt den Status zurück
        FakeCalendarServer::$Available = true;
        $this->assertTrue($Intf->Update());
        $this->assertSame(102, IPS_GetInstance($Iid)['InstanceStatus']);
    }

    public function testDefaultConfiguration(): void
    {
        $Iid = IPS_CreateInstance(self::ModuleID);
        $this->assertSame(self::DefaultURL, IPS_GetProperty($Iid, 'BaseURL'));
        $this->assertSame(2, IPS_GetProperty($Iid, 'Region'));
    }

    public function testVariables(): void
    {
        $Iid = $this->createInstance(self::InvalidURL);
        $Intf = IPS\InstanceManager::getInstanceInterface($Iid);
        $Definitions = json_decode(file_get_contents(__DIR__ . '/presentations.json'), true);
        $Expected = [
            'IsSchoolHoliday'         => [VARIABLETYPE_BOOLEAN, 'Is school holiday'],
            'SchoolHoliday'           => [VARIABLETYPE_STRING, 'School holiday'],
            'SchoolHolidayEnd'        => [VARIABLETYPE_INTEGER, 'End of school holiday'],
            'DaysUntilEnd'            => [VARIABLETYPE_INTEGER, 'Days until end of school holiday'],
            'IsSchoolHolidayTomorrow' => [VARIABLETYPE_BOOLEAN, 'Is school holiday tomorrow'],
            'NextSchoolHoliday'       => [VARIABLETYPE_STRING, 'Next school holiday'],
            'SchoolHolidayStart'      => [VARIABLETYPE_INTEGER, 'Start of school holiday'],
            'DaysUntilStart'          => [VARIABLETYPE_INTEGER, 'Days until start of school holiday']
        ];
        $this->assertCount(count($Expected), IPS_GetChildrenIDs($Iid));
        foreach ($Expected as $Ident => [$Type, $Name]) {
            $Vid = IPS_GetObjectIDByIdent($Ident, $Iid);
            $Variable = IPS_GetVariable($Vid);
            $this->assertSame($Type, $Variable['VariableType'], $Ident);
            $this->assertSame($Intf->Translate($Name), IPS_GetName($Vid), $Ident);
            // Jeder Parameter der Darstellung muss für diesen Variablentyp bekannt sein
            $Presentation = $Variable['VariablePresentation'];
            $this->assertArrayHasKey($Presentation['PRESENTATION'], $Definitions, $Ident);
            $Definition = $Definitions[$Presentation['PRESENTATION']];
            if (isset($Definition['variableType'])) {
                $this->assertContains($Type, $Definition['variableType'], $Ident);
            }
            $Allowed = $Definition['parameters'];
            $OptionFields = [];
            $IntervalFields = [];
            foreach ($Definition['groups'] as $Group) {
                if (in_array($Type, $Group['variableType'], true)) {
                    $Allowed = array_merge($Allowed, $Group['parameters']);
                    $OptionFields = $Group['OPTIONS'] ?? [];
                    $IntervalFields = $Group['INTERVALS'] ?? [];
                }
            }
            foreach ($Presentation as $Parameter => $Value) {
                if ($Parameter == 'PRESENTATION') {
                    continue;
                }
                $this->assertContains($Parameter, $Allowed, $Ident . ': ' . $Parameter);
                if (isset($Definition['types'][$Parameter])) {
                    // Ein falscher Typ ergibt „Parameter … has wrong type“ und die Variable zeigt den Rohwert
                    $this->assertSame($Definition['types'][$Parameter], gettype($Value), $Ident . ': ' . $Parameter);
                }
                if ($Parameter == 'INTERVALS') {
                    foreach (json_decode($Value, true) as $Interval) {
                        $this->assertSame([], array_diff(array_keys($Interval), $IntervalFields), $Ident . ': unbekannte Felder in INTERVALS');
                    }
                }
                if ($Parameter == 'OPTIONS') {
                    foreach (json_decode($Value, true) as $Option) {
                        $this->assertSame([], array_diff(array_keys($Option), $OptionFields), $Ident . ': unbekannte Felder in OPTIONS');
                    }
                }
            }
        }
    }

    public function testMigrateLegacyConfiguration(): void
    {
        $Intf = IPS\InstanceManager::getInstanceInterface(IPS_CreateInstance(self::ModuleID));
        $Result = json_decode($Intf->Migrate(json_encode([
            'configuration' => ['Area' => 7, 'BaseURL' => 'http://www.schulferien.org/iCal/Ferien/icals/Ferien_'],
            'attributes'    => []
        ])), true);
        $this->assertSame(['BaseURL' => self::DefaultURL, 'Region' => 7], $this->sorted($Result['configuration']));
    }

    public function testMigrateReplacesLegacyURLWithoutArea(): void
    {
        $Intf = IPS\InstanceManager::getInstanceInterface(IPS_CreateInstance(self::ModuleID));
        $Result = json_decode($Intf->Migrate(json_encode([
            'configuration' => ['Region' => 3, 'BaseURL' => 'https://www.schulferien.org/downloads/ical4.php']
        ])), true);
        $this->assertSame(['BaseURL' => self::DefaultURL, 'Region' => 3], $this->sorted($Result['configuration']));
    }

    public function testMigrateKeepsCurrentConfiguration(): void
    {
        $Intf = IPS\InstanceManager::getInstanceInterface(IPS_CreateInstance(self::ModuleID));
        $Configuration = ['BaseURL' => 'https://example.com/ical4.php', 'Region' => 15];
        $Result = json_decode($Intf->Migrate(json_encode(['configuration' => $Configuration])), true);
        $this->assertSame($Configuration, $this->sorted($Result['configuration']));
    }

    private function createInstance(string $URL): int
    {
        $Iid = IPS_CreateInstance(self::ModuleID);
        IPS_SetConfiguration($Iid, json_encode(['BaseURL' => $URL]));
        IPS_ApplyChanges($Iid);
        return $Iid;
    }

    private function sorted(array $Data): array
    {
        ksort($Data);
        return $Data;
    }
}

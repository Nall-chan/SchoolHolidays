<?php

declare(strict_types=1);

/**
 * @addtogroup schulferien
 * @{
 *
 * @file          module.php
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       3.10
 */
require_once dirname(__DIR__) . '/libs/SchoolHolidaysConstants.php';
require_once dirname(__DIR__) . '/libs/HolidayCalendar.php';

use SchoolHolidays\HolidayCalendar;
use SchoolHolidays\InstanceStatus;
use SchoolHolidays\Property;
use SchoolHolidays\Provider;
use SchoolHolidays\Timer;
use SchoolHolidays\Variable;

/**
 * Schulferien ist die Klasse für das Symcon-Modul 'Schulferien'.
 * Sie liest den Ferienkalender eines Bundeslandes von schulferien.eu und zeigt an, ob heute Ferien sind.
 * Erweitert IPSModuleStrict.
 */
class Schulferien extends IPSModuleStrict
{
    /**
     * Interne Funktion des SDK.
     */
    public function Create(): void
    {
        parent::Create();
        $this->RegisterPropertyInteger(Property::Region, 2);
        $this->RegisterPropertyString(Property::BaseURL, Provider::DefaultURL);
        $this->RegisterTimer(Timer::Update, 0, 'SCHOOL_Update($_IPS[\'TARGET\']);');
    }

    /**
     * Interne Funktion des SDK.
     * Übernimmt die Einstellungen älterer Versionen (Eigenschaft 'Area', Adresse von schulferien.org).
     *
     * @param string $JSONData Die gespeicherten Daten der Instanz.
     *
     * @return string Die angepassten Daten der Instanz.
     */
    public function Migrate(string $JSONData): string
    {
        $Data = json_decode($JSONData);
        if (!isset($Data->configuration)) {
            return $JSONData;
        }
        if (isset($Data->configuration->{Property::LegacyArea})) {
            $Data->configuration->{Property::Region} = $Data->configuration->{Property::LegacyArea};
            unset($Data->configuration->{Property::LegacyArea});
        }
        if (isset($Data->configuration->{Property::BaseURL}) && (stripos($Data->configuration->{Property::BaseURL}, Provider::LegacyHost) !== false)) {
            $Data->configuration->{Property::BaseURL} = Provider::DefaultURL;
        }
        return json_encode($Data);
    }

    /**
     * Interne Funktion des SDK.
     */
    public function ApplyChanges(): void
    {
        parent::ApplyChanges();
        $this->RegisterMessage(0, IPS_KERNELSTARTED);
        $this->RegisterVariableBoolean(
            Variable::IsSchoolHoliday,
            $this->Translate('Is school holiday'),
            [
                'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                'OPTIONS'      => json_encode([
                    [
                        'Value'              => false,
                        'Caption'            => $this->Translate('No'),
                        'IconActive'         => false,
                        'IconValue'          => '',
                        'ColorActive'        => false,
                        'ColorValue'         => -1,
                        'ContentColorActive' => false,
                        'ContentColorValue'  => -1
                    ],
                    [
                        'Value'              => true,
                        'Caption'            => $this->Translate('Yes'),
                        'IconActive'         => false,
                        'IconValue'          => '',
                        'ColorActive'        => false,
                        'ColorValue'         => -1,
                        'ContentColorActive' => false,
                        'ContentColorValue'  => -1
                    ]
                ])
            ]
        );
        $this->RegisterVariableString(
            Variable::SchoolHoliday,
            $this->Translate('School holiday'),
            [
                'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION
            ]
        );
        if (!$this->IsValidURL()) {
            $this->SetTimerInterval(Timer::Update, 0);
            $this->SetStatus(InstanceStatus::InvalidURL);
            return;
        }
        $this->SetStatus(IS_ACTIVE);
        // Der Abruf startet erst, wenn der Kernel bereit ist (siehe MessageSink)
        if (IPS_GetKernelRunlevel() != KR_READY) {
            return;
        }
        $this->Update();
    }

    /**
     * Interne Funktion des SDK.
     * Startet den ersten Abruf, sobald der Kernel bereit ist.
     *
     * @param int   $TimeStamp Zeitpunkt der Nachricht.
     * @param int   $SenderID  Absender der Nachricht.
     * @param int   $Message   Typ der Nachricht.
     * @param array $Data      Daten der Nachricht.
     */
    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void
    {
        if (($Message == IPS_KERNELSTARTED) && $this->IsValidURL()) {
            $this->Update();
        }
    }

    /**
     * Symcon-Instanz-Funktion 'SCHOOL_Update'.
     * Liest den Ferienkalender und befüllt die Statusvariablen.
     * Der nächste Abruf erfolgt kurz nach Mitternacht, nach einem Fehler bereits nach 15 Minuten.
     *
     * @return bool True bei Erfolg, sonst false.
     */
    public function Update(): bool
    {
        if (!$this->IsValidURL()) {
            echo $this->Translate('Invalid URL.') . PHP_EOL;
            return false;
        }
        try {
            $Events = $this->LoadEvents();
        } catch (Exception $Exception) {
            $this->SendDebug('ERROR', $Exception->getMessage(), 0);
            $this->SetStatus(InstanceStatus::LoadError);
            $this->SetTimerInterval(Timer::Update, Timer::RetrySeconds * 1000);
            echo $this->Translate('Calendar could not be loaded.') . PHP_EOL;
            return false;
        }
        $this->SetStatus(IS_ACTIVE);
        $Holiday = HolidayCalendar::Find($Events, date('Ymd'));
        $this->SendDebug('FOUND', $Holiday, 0);
        $this->SetValue(Variable::SchoolHoliday, ($Holiday == '') ? $this->Translate('No school holidays') : $Holiday);
        $this->SetValue(Variable::IsSchoolHoliday, $Holiday != '');
        $this->SetTimerInterval(Timer::Update, (strtotime('tomorrow') - time() + Timer::SecondsAfterMidnight) * 1000);
        return true;
    }

    /**
     * Prüft, ob die eingestellte Adresse eine http(s)-Adresse ist.
     * Andere Schemata (z. B. lokale Dateien) werden nicht geladen.
     *
     * @return bool True, wenn die Adresse gültig ist.
     */
    private function IsValidURL(): bool
    {
        $URL = $this->ReadPropertyString(Property::BaseURL);
        if (filter_var($URL, FILTER_VALIDATE_URL) === false) {
            return false;
        }
        return in_array(strtolower((string) parse_url($URL, PHP_URL_SCHEME)), ['http', 'https'], true);
    }

    /**
     * Lädt die Ferientermine des aktuellen Jahres.
     * Im Januar zusätzlich die des Vorjahres, da die Weihnachtsferien nur im Kalender des Jahres stehen, in dem sie beginnen.
     *
     * @throws Exception Wenn ein Kalender nicht geladen werden konnte.
     *
     * @return array<int, array{Name: string, Start: string, End: string}> Die Ferientermine.
     */
    private function LoadEvents(): array
    {
        $Year = (int) date('Y');
        $Events = [];
        if ((int) date('n') == 1) {
            $Events = HolidayCalendar::Parse($this->LoadCalendar($Year - 1));
        }
        return array_merge($Events, HolidayCalendar::Parse($this->LoadCalendar($Year)));
    }

    /**
     * Lädt den Kalender eines Jahres vom Anbieter.
     *
     * @param int $Year Das Jahr.
     *
     * @throws Exception Wenn der Kalender nicht geladen werden konnte.
     *
     * @return string Der Kalender im iCal-Format.
     */
    private function LoadCalendar(int $Year): string
    {
        $Link = $this->ReadPropertyString(Property::BaseURL) . '?' . http_build_query([
            'land' => $this->ReadPropertyInteger(Property::Region),
            'type' => 1,
            'year' => $Year
        ]);
        $this->SendDebug('GET', $Link, 0);
        $Context = stream_context_create(['http' => ['timeout' => Provider::Timeout]]);
        $Data = @file_get_contents($Link, false, $Context);
        if ($Data === false) {
            throw new Exception('Cannot load iCal data for ' . $Year);
        }
        $this->SendDebug('BYTES', (string) strlen($Data), 0);
        if (!HolidayCalendar::IsCalendar($Data)) {
            throw new Exception('No iCal data received for ' . $Year);
        }
        return $Data;
    }
}

/* @} */

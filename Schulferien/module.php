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

use SchoolHolidays\Attribute;
use SchoolHolidays\HolidayCalendar;
use SchoolHolidays\InstanceStatus;
use SchoolHolidays\Presentation;
use SchoolHolidays\Property;
use SchoolHolidays\Provider;
use SchoolHolidays\Timer;
use SchoolHolidays\Variable;

/**
 * Schulferien ist die Klasse für das Symcon-Modul 'Schulferien'.
 * Sie liest den Ferienkalender eines Bundeslandes von schulferien.eu und zeigt an, ob heute oder morgen Ferien sind,
 * wann die Ferien enden und wann die nächsten Ferien beginnen.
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
        $this->RegisterAttributeString(Attribute::Calendar, '');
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
        $this->RegisterVariableBoolean(Variable::IsSchoolHoliday, $this->Translate('Is school holiday'), $this->YesNoPresentation(), 1);
        $this->RegisterVariableString(Variable::SchoolHoliday, $this->Translate('School holiday'), ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION], 2);
        $this->RegisterVariableInteger(Variable::End, $this->Translate('End of school holiday'), $this->DatePresentation(), 3);
        $this->RegisterVariableInteger(Variable::DaysUntilEnd, $this->Translate('Days until end of school holiday'), $this->DaysPresentation(), 4);
        $this->RegisterVariableBoolean(Variable::IsSchoolHolidayTomorrow, $this->Translate('Is school holiday tomorrow'), $this->YesNoPresentation(), 5);
        $this->RegisterVariableString(Variable::NextSchoolHoliday, $this->Translate('Next school holiday'), ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION], 6);
        $this->RegisterVariableInteger(Variable::Start, $this->Translate('Start of school holiday'), $this->DatePresentation(), 7);
        $this->RegisterVariableInteger(Variable::DaysUntilStart, $this->Translate('Days until start of school holiday'), $this->DaysPresentation(), 8);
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
     * Schlägt der Abruf fehl, werden die Statusvariablen aus den zuletzt geladenen Terminen berechnet.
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
        // Der Zwischenspeicher gilt nur für die Einstellungen, mit denen er geladen wurde
        $CacheKey = md5($this->ReadPropertyString(Property::BaseURL) . '|' . $this->ReadPropertyInteger(Property::Region));
        $Result = true;
        try {
            $Events = $this->LoadEvents();
            $this->WriteAttributeString(Attribute::Calendar, json_encode(['Key' => $CacheKey, 'Events' => $Events]));
            $this->SetStatus(IS_ACTIVE);
            $this->SetTimerInterval(Timer::Update, (strtotime('tomorrow') - time() + Timer::SecondsAfterMidnight) * 1000);
        } catch (Exception $Exception) {
            $this->SendDebug('ERROR', $Exception->getMessage(), 0);
            $this->SetStatus(InstanceStatus::LoadError);
            $this->SetTimerInterval(Timer::Update, Timer::RetrySeconds * 1000);
            echo $this->Translate('Calendar could not be loaded.') . PHP_EOL;
            $Result = false;
            // Mit den zuletzt geladenen Terminen weiterrechnen; ohne diese behalten die Variablen ihren Wert
            $Cache = json_decode($this->ReadAttributeString(Attribute::Calendar), true);
            if (!is_array($Cache) || (($Cache['Key'] ?? '') !== $CacheKey) || !is_array($Cache['Events'] ?? null)) {
                return false;
            }
            $Events = $Cache['Events'];
        }
        $State = HolidayCalendar::Evaluate($Events, date('Ymd'));
        $this->SendDebug('STATE', json_encode($State), 0);
        $this->SetValue(Variable::IsSchoolHoliday, $State[HolidayCalendar::Holiday] != '');
        $this->SetValue(Variable::SchoolHoliday, ($State[HolidayCalendar::Holiday] == '') ? $this->Translate('No school holidays') : $State[HolidayCalendar::Holiday]);
        $this->SetValue(Variable::End, $this->ToTimestamp($State[HolidayCalendar::LastDay]));
        $this->SetValue(Variable::DaysUntilEnd, $State[HolidayCalendar::DaysUntilEnd]);
        $this->SetValue(Variable::IsSchoolHolidayTomorrow, $State[HolidayCalendar::Tomorrow]);
        $this->SetValue(Variable::NextSchoolHoliday, $State[HolidayCalendar::Next]);
        $this->SetValue(Variable::Start, $this->ToTimestamp($State[HolidayCalendar::NextStart]));
        $this->SetValue(Variable::DaysUntilStart, $State[HolidayCalendar::DaysUntilStart]);
        return $Result;
    }

    /**
     * Darstellung für Wahrheitswerte als „Ja“ bzw. „Nein“.
     *
     * @return array Die Darstellung für RegisterVariableBoolean.
     */
    private function YesNoPresentation(): array
    {
        $Options = [];
        foreach ([false => 'No', true => 'Yes'] as $Value => $Caption) {
            $Options[] = [
                'Value'              => (bool) $Value,
                'Caption'            => $this->Translate($Caption),
                'IconActive'         => false,
                'IconValue'          => '',
                'ColorActive'        => false,
                'ColorValue'         => -1,
                'ContentColorActive' => false,
                'ContentColorValue'  => -1
            ];
        }
        return [
            'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
            'OPTIONS'      => json_encode($Options)
        ];
    }

    /**
     * Darstellung für ein Datum mit Wochentag, ohne Uhrzeit.
     *
     * @return array Die Darstellung für RegisterVariableInteger.
     */
    private function DatePresentation(): array
    {
        return [
            'PRESENTATION'    => Presentation::DateTime,
            'DATE'            => 1,
            'TIME'            => 0,
            'DAY_OF_THE_WEEK' => true,
            'MONTH_TEXT'      => false
        ];
    }

    /**
     * Darstellung für eine Anzahl Tage.
     * Ohne Intervall für „1 Tag“: Das klassische WebFront zeigt dessen Suffix bei jedem Wert an.
     *
     * @return array Die Darstellung für RegisterVariableInteger.
     */
    private function DaysPresentation(): array
    {
        return [
            'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
            'DIGITS'       => 0,
            'SUFFIX'       => $this->Translate(' days')
        ];
    }

    /**
     * Wandelt einen Tag in einen Zeitstempel (Mitternacht, Ortszeit).
     *
     * @param string $Day Der Tag im Format JJJJMMTT oder ein leerer String.
     *
     * @return int Der Zeitstempel oder 0, wenn kein Tag bekannt ist.
     */
    private function ToTimestamp(string $Day): int
    {
        if (strlen($Day) != 8) {
            return 0;
        }
        return mktime(0, 0, 0, (int) substr($Day, 4, 2), (int) substr($Day, 6, 2), (int) substr($Day, 0, 4));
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
     * Stehen im Kalender keine kommenden Ferien mehr, zusätzlich die des Folgejahres.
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
        $Events = array_merge($Events, HolidayCalendar::Parse($this->LoadCalendar($Year)));
        if (HolidayCalendar::Evaluate($Events, date('Ymd'))[HolidayCalendar::Next] == '') {
            try {
                $Events = array_merge($Events, HolidayCalendar::Parse($this->LoadCalendar($Year + 1)));
            } catch (Exception $Exception) {
                // Zusatzabfrage: Ohne Folgejahr bleiben nur die nächsten Ferien unbekannt
                $this->SendDebug('ERROR', $Exception->getMessage(), 0);
            }
        }
        return $Events;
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

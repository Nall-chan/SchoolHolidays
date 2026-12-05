<?php

declare(strict_types=1);

/**
 * @addtogroup schulferien
 * @{
 *
 * @file          SchoolHolidaysConstants.php
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       3.10
 */

namespace SchoolHolidays;

/**
 * Namen der Eigenschaften der Instanz.
 */
class Property
{
    public const Region = 'Region';
    public const BaseURL = 'BaseURL';

    /**
     * Name der Eigenschaft für das Bundesland bis Version 1.x.
     */
    public const LegacyArea = 'Area';
}

/**
 * Idents der Statusvariablen.
 */
class Variable
{
    public const IsSchoolHoliday = 'IsSchoolHoliday';
    public const SchoolHoliday = 'SchoolHoliday';
    public const End = 'SchoolHolidayEnd';
    public const DaysUntilEnd = 'DaysUntilEnd';
    public const IsSchoolHolidayTomorrow = 'IsSchoolHolidayTomorrow';
    public const NextSchoolHoliday = 'NextSchoolHoliday';
    public const Start = 'SchoolHolidayStart';
    public const DaysUntilStart = 'DaysUntilStart';
}

/**
 * Namen der Attribute der Instanz.
 */
class Attribute
{
    /**
     * Zuletzt geladene Ferientermine als JSON, damit die Werte auch ohne erreichbaren Anbieter stimmen.
     */
    public const Calendar = 'Calendar';
}

/**
 * Darstellungen, deren Kernel-Konstanten es nicht in jeder unterstützten Symcon-Version gibt.
 */
class Presentation
{
    /**
     * Darstellung Datum/Uhrzeit.
     */
    public const DateTime = '{497C4845-27FA-6E4F-AE37-5D951D3BDBF9}';
}

/**
 * Namen der Timer.
 */
class Timer
{
    public const Update = 'UpdateSchoolHolidays';

    /**
     * Abstand in Sekunden, nach dem ein fehlgeschlagener Abruf wiederholt wird.
     */
    public const RetrySeconds = 900;

    /**
     * Sekunden nach Mitternacht, zu denen der tägliche Abruf startet.
     */
    public const SecondsAfterMidnight = 5;
}

/**
 * Statuscodes der Instanz (201 = IS_EBASE + 1).
 */
class InstanceStatus
{
    public const LoadError = 201;
    public const InvalidURL = 202;
}

/**
 * Angaben zum Anbieter des Ferienkalenders.
 */
class Provider
{
    public const DefaultURL = 'https://www.schulferien.eu/downloads/ical4.php';

    /**
     * Domain des Anbieters bis Version 1.x.
     */
    public const LegacyHost = 'schulferien.org';

    /**
     * Zeitlimit eines Abrufs in Sekunden.
     */
    public const Timeout = 10;
}

/* @} */

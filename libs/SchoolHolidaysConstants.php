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

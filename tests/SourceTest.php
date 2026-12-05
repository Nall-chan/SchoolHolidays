<?php

declare(strict_types=1);

include_once __DIR__ . '/stubs/autoload.php';

use PHPUnit\Framework\TestCase;

/**
 * Prüfungen des Quelltextes, die weder die Stubs noch Symcon selbst abfangen.
 */
class SourceTest extends TestCase
{
    private const Prefix = 'SCHOOL';

    private const Module = 'Schulferien';

    /**
     * Kernel-Konstanten, die es in der Mindestversion (library.json, 8.1) gibt.
     * Neue Konstanten nur nach Prüfung der Mindestversion ergänzen: Eine fehlende Konstante ist ein Fatal Error,
     * die Stubs definieren aber alle Konstanten.
     */
    private const AllowedKernelConstants = ['IS_ACTIVE', 'IPS_KERNELSTARTED', 'KR_READY', 'VARIABLE_PRESENTATION_VALUE_PRESENTATION'];

    /**
     * Symcon legt für jede öffentliche Methode die globale Funktion SCHOOL_<Methode> an.
     * Kollidiert sie mit einer PHP-Funktion, startet kein PHP mehr („failed to fill whole buffer“).
     */
    public function testInstanceFunctionsDoNotCollideWithPHP(): void
    {
        $Internal = get_defined_functions()['internal'];
        require_once $this->moduleFolder() . '/module.php';
        foreach ((new ReflectionClass(self::Module))->getMethods(ReflectionMethod::IS_PUBLIC) as $Method) {
            $this->assertNotContains(strtolower(self::Prefix . '_' . $Method->getName()), $Internal, $Method->getName());
        }
    }

    public function testOnlyKernelConstantsOfMinimumVersion(): void
    {
        $UserConstants = array_keys(get_defined_constants(true)['user']);
        foreach ($this->sourceFiles() as $File) {
            $Tokens = token_get_all(file_get_contents($File));
            foreach ($Tokens as $Index => $Token) {
                if (!is_array($Token) || ($Token[0] !== T_STRING) || !in_array($Token[1], $UserConstants, true)) {
                    continue;
                }
                // Klassenkonstanten (Foo::Bar) überspringen
                $Previous = $Tokens[$Index - 1] ?? null;
                if (is_array($Previous) && ($Previous[0] === T_DOUBLE_COLON)) {
                    continue;
                }
                $this->assertContains($Token[1], self::AllowedKernelConstants, basename($File) . ' Zeile ' . $Token[2]);
            }
        }
    }

    /**
     * Jeder Text in $this->Translate('…') und jede Beschriftung im Formular muss in der locale.json stehen.
     * Die Namen der Bundesländer (Auswahlliste) sind Eigennamen und werden nicht übersetzt.
     */
    public function testAllTextsAreTranslated(): void
    {
        $Locale = $this->locale();
        preg_match_all("/Translate\\('((?:[^'\\\\]|\\\\.)*)'\\)/", file_get_contents($this->moduleFolder() . '/module.php'), $Matches);
        $Form = json_decode(file_get_contents($this->moduleFolder() . '/form.json'), true);
        $this->assertIsArray($Form);
        // 'Yes' und 'No' werden über eine Variable übersetzt
        $Texts = array_merge($Matches[1], ['Yes', 'No'], $this->captions($Form));
        $this->assertNotEmpty($Matches[1]);
        foreach (array_unique($Texts) as $Text) {
            $this->assertArrayHasKey($Text, $Locale);
        }
    }

    /**
     * Veraltete Schreibweise 'label' wird im Formular nicht mehr verwendet.
     */
    public function testFormUsesCaptions(): void
    {
        $this->assertStringNotContainsString('"label"', file_get_contents($this->moduleFolder() . '/form.json'));
    }

    /**
     * Der Modulname wird nur übersetzt, wenn er als Schlüssel in der locale.json steht; aliases bleibt leer.
     */
    public function testModuleNameIsTranslated(): void
    {
        $Module = json_decode(file_get_contents($this->moduleFolder() . '/module.json'), true);
        $this->assertArrayHasKey($Module['name'], $this->locale());
        $this->assertSame([], $Module['aliases']);
    }

    /**
     * RegisterVariable… speichert den Namen unverändert. Er muss deshalb per $this->Translate('…') übergeben werden.
     */
    public function testVariableNamesUseTranslate(): void
    {
        preg_match_all('/RegisterVariable\\w+\\([^,]+,\\s*([^,]+),/', file_get_contents($this->moduleFolder() . '/module.php'), $Matches);
        $this->assertCount(8, $Matches[1]);
        foreach ($Matches[1] as $Name) {
            $this->assertMatchesRegularExpression("/^\\\$this->Translate\\('/", trim($Name));
        }
    }

    /**
     * Die Stubs melden immer KR_READY. Der Schutz vor einem Abruf während des Kernelstarts wird deshalb im Quelltext geprüft.
     */
    public function testNoRequestBeforeKernelReady(): void
    {
        $Source = file_get_contents($this->moduleFolder() . '/module.php');
        $this->assertStringContainsString('RegisterMessage(0, IPS_KERNELSTARTED)', $Source);
        $Guard = strpos($Source, 'IPS_GetKernelRunlevel() != KR_READY');
        $this->assertNotFalse($Guard);
        $ApplyChanges = strpos($Source, 'function ApplyChanges');
        $MessageSink = strpos($Source, 'function MessageSink');
        $this->assertGreaterThan($ApplyChanges, $Guard);
        $this->assertLessThan($MessageSink, $Guard);
        // Der einzige Update-Aufruf in ApplyChanges steht hinter dem Schutz
        $this->assertGreaterThan($Guard, strpos($Source, '$this->Update()', $ApplyChanges));
    }

    /**
     * Fehler werden per echo gemeldet, trigger_error hängt eine zweite Meldung an.
     */
    public function testNoTriggerError(): void
    {
        foreach ($this->sourceFiles() as $File) {
            $this->assertStringNotContainsString('trigger_error', file_get_contents($File), basename($File));
        }
    }

    /**
     * Die Statuscodes des Moduls stehen mit Beschriftung im Formular.
     */
    public function testStatusCodesInForm(): void
    {
        require_once __DIR__ . '/../libs/SchoolHolidaysConstants.php';
        $Form = json_decode(file_get_contents($this->moduleFolder() . '/form.json'), true);
        $Codes = array_column($Form['status'], 'code');
        foreach ((new ReflectionClass(SchoolHolidays\InstanceStatus::class))->getConstants() as $Name => $Code) {
            $this->assertContains($Code, $Codes, $Name);
        }
    }

    private function moduleFolder(): string
    {
        return __DIR__ . '/../' . self::Module;
    }

    /**
     * @return string[]
     */
    private function sourceFiles(): array
    {
        return array_merge(glob(__DIR__ . '/../libs/*.php'), [$this->moduleFolder() . '/module.php']);
    }

    /**
     * @return array<string, string>
     */
    private function locale(): array
    {
        $Locale = json_decode(file_get_contents($this->moduleFolder() . '/locale.json'), true);
        $this->assertIsArray($Locale);
        return $Locale['translations']['de'];
    }

    /**
     * Beschriftungen (caption) im Formular, ohne die Einträge von Auswahllisten (options).
     *
     * @return string[]
     */
    private function captions(array $Node): array
    {
        $Captions = [];
        foreach ($Node as $Key => $Value) {
            if ($Key === 'options') {
                continue;
            }
            if (is_array($Value)) {
                $Captions = array_merge($Captions, $this->captions($Value));
            } elseif ($Key === 'caption') {
                $Captions[] = $Value;
            }
        }
        return $Captions;
    }
}

<?php

declare(strict_types=1);

namespace Manuxi\SuluDashboardBundle\Tests\Unit\System;

use Manuxi\SuluDashboardBundle\System\AuditResult;
use Manuxi\SuluDashboardBundle\System\ComposerAuditRunner;
use Manuxi\SuluDashboardBundle\System\ComposerCommand;
use Manuxi\SuluDashboardBundle\System\ComposerJson;
use Manuxi\SuluDashboardBundle\System\ComposerOutdatedRunner;
use PHPUnit\Framework\TestCase;

/**
 * Some hosts print a PHP warning at every start of the PHP CLI, on STDOUT and in front of the JSON of Composer. The
 * check must still read the JSON.
 */
class ComposerOutputTest extends TestCase
{
    private const WARNING = "PHP Warning:  Version warning: Imagick was compiled against ImageMagick version 1692 but version 1693 is loaded. Imagick will run but may behave surprisingly in Unknown on line 0\n";

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/sulu_dashboard_output_' . bin2hex(random_bytes(4));
        mkdir($this->directory, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->directory);
    }

    public function testJsonAloneIsRead(): void
    {
        $this->assertSame(['advisories' => []], ComposerJson::decode('{"advisories":[]}'));
    }

    public function testJsonAfterAWarningIsRead(): void
    {
        $this->assertSame(['advisories' => []], ComposerJson::decode(self::WARNING . "\n{\n    \"advisories\": []\n}\n"));
    }

    public function testOutputWithoutJsonIsNull(): void
    {
        $this->assertNull(ComposerJson::decode(''));
        $this->assertNull(ComposerJson::decode(self::WARNING));
        $this->assertNull(ComposerJson::decode(self::WARNING . "{ broken\n"));
        $this->assertNull(ComposerJson::decode('"a string"'));
    }

    public function testAComposerPharIsStartedWithTheWarningsOfPhpOnStderr(): void
    {
        $phar = $this->directory . '/composer.phar';
        file_put_contents($phar, '<?php');

        $command = ComposerCommand::resolve($phar);

        $this->assertNotNull($command);
        $this->assertSame([...ComposerCommand::PHP_OPTIONS, $phar], \array_slice($command, 1));
        $this->assertSame(['-d', 'display_startup_errors=0', '-d', 'display_errors=stderr'], ComposerCommand::PHP_OPTIONS);
    }

    public function testAWarningOfPhpInsideComposerDoesNotReachTheJson(): void
    {
        // with display_errors=stderr the warning goes to STDERR, STDOUT holds only the JSON
        $composer = $this->fakeComposer('trigger_error("Imagick version warning", E_USER_WARNING); echo \'{"advisories":[]}\';');

        $this->assertSame(AuditResult::OK, (new ComposerAuditRunner($this->directory, $composer))->run()->status);
    }

    public function testTheAuditFindsTheAdvisoriesBehindAWarning(): void
    {
        $json = json_encode(['advisories' => ['vendor/one' => [['advisoryId' => 'PKSA-1', 'packageName' => 'vendor/one', 'title' => 'Token forgery', 'severity' => 'medium']]]], \JSON_PRETTY_PRINT);
        $composer = $this->fakeComposer('echo ' . var_export(self::WARNING . $json, true) . '; exit(1);');

        $result = (new ComposerAuditRunner($this->directory, $composer, 30, static fn (): string => '1.0.0'))->run();

        $this->assertSame(AuditResult::VULNERABLE, $result->status);
        $this->assertSame(['PKSA-1'], array_column($result->advisories, 'id'));
        $this->assertSame(['medium'], array_column($result->advisories, 'severity'));
    }

    public function testTheUpdatesAreFoundBehindAWarning(): void
    {
        $json = json_encode(['locked' => [['name' => 'sulu/sulu', 'version' => '3.0.9', 'latest' => '3.0.10']]], \JSON_PRETTY_PRINT);
        $composer = $this->fakeComposer('echo ' . var_export(self::WARNING . $json, true) . ';');

        $runner = new ComposerOutdatedRunner($this->directory, $composer);

        $this->assertSame([['package' => 'sulu/sulu', 'installed' => '3.0.9', 'latest' => '3.0.10']], $runner->run());
        $this->assertNull($runner->failure());
    }

    public function testAWarningWithoutJsonIsStillAFailure(): void
    {
        $composer = $this->fakeComposer('echo ' . var_export(self::WARNING, true) . '; exit(1);');

        $this->assertSame(AuditResult::UNAVAILABLE, (new ComposerAuditRunner($this->directory, $composer))->run()->status);

        $runner = new ComposerOutdatedRunner($this->directory, $composer);
        $this->assertNull($runner->run());
        $this->assertNotNull($runner->failure());
    }

    /**
     * A "composer.phar" that prints what the test needs, run with the PHP of the test.
     */
    private function fakeComposer(string $php): string
    {
        $file = $this->directory . '/composer.phar';
        file_put_contents($file, "<?php\n" . $php);

        return $file;
    }

    private function removeTree(string $path): void
    {
        if (!is_dir($path) || is_link($path)) {
            if (file_exists($path) || is_link($path)) {
                unlink($path);
            }

            return;
        }

        foreach (scandir($path) ?: [] as $entry) {
            if ('.' !== $entry && '..' !== $entry) {
                $this->removeTree($path . '/' . $entry);
            }
        }
        rmdir($path);
    }
}

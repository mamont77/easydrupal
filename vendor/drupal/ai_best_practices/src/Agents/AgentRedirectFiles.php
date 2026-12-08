<?php

declare(strict_types=1);

namespace Drupal\AiBestPractices\Agents;

use Composer\IO\IOInterface;
use Drupal\AiBestPractices\PathSecurity;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Installs thin redirect files (GEMINI.md) at the consumer project root.
 *
 * CLAUDE.md is not one of them: Claude Code reads AGENTS.md directly. A
 * CLAUDE.md already in the project is project-owned and is left alone, but
 * when it does not import AGENTS.md, Claude Code reads it instead of
 * AGENTS.md, so sync() warns.
 */
final class AgentRedirectFiles
{
    /** @var array<string, string> destination basename => path inside package relative to package root */
    private const FILES = [
        'GEMINI.md' => '.agents/GEMINI.md',
    ];

    public static function sync(
        string $projectRoot,
        string $packageRoot,
        Filesystem $filesystem,
        ?IOInterface $io,
    ): void {
        $projectRoot = PathSecurity::joinPaths($projectRoot);
        $packageRoot = PathSecurity::joinPaths($packageRoot);

        foreach (self::FILES as $basename => $relativeSource) {
            $destination = PathSecurity::joinPaths($projectRoot, $basename);
            $source = PathSecurity::joinPaths($packageRoot, $relativeSource);

            if (!PathSecurity::isPathWithinBase($destination, $projectRoot)) {
                throw new \InvalidArgumentException('Destination escapes project root: '.$destination);
            }

            if (!$filesystem->exists($source)) {
                throw new \RuntimeException('Missing package source at '.$source);
            }

            if ($filesystem->exists($destination)) {
                if (null !== $io) {
                    $io->writeError(sprintf(
                        '<warning>drupal/ai_best_practices: %s already exists at project root; left unchanged. Point it at AGENTS.md so tools load the canonical Drupal AI context from this package (see vendor/drupal/ai_best_practices/.agents/SETUP.md).</warning>',
                        $basename
                    ));
                }

                continue;
            }

            $body = str_replace("\r\n", "\n", (string) file_get_contents($source));
            $filesystem->dumpFile($destination, $body);
            if (null !== $io) {
                $io->write(sprintf('<info>drupal/ai_best_practices: added %s</info>', $basename));
            }
        }

        self::warnIfClaudeMdSkipsAgentsMd($projectRoot, $filesystem, $io);
    }

    /**
     * Warns when a root CLAUDE.md exists without an @AGENTS.md import.
     *
     * Claude Code reads AGENTS.md only when there is no CLAUDE.md, so such a
     * file silently hides this package's guidance from Claude Code.
     */
    private static function warnIfClaudeMdSkipsAgentsMd(string $projectRoot, Filesystem $filesystem, ?IOInterface $io): void
    {
        if (null === $io) {
            return;
        }

        $claudeMd = PathSecurity::joinPaths($projectRoot, 'CLAUDE.md');
        if (!$filesystem->exists($claudeMd) || !is_file($claudeMd)) {
            return;
        }

        $contents = (string) file_get_contents($claudeMd);
        if (str_contains($contents, '@AGENTS.md')) {
            return;
        }

        $io->writeError('<warning>drupal/ai_best_practices: CLAUDE.md exists but does not import AGENTS.md, so Claude Code will not load this package\'s guidance. Add a line containing @AGENTS.md (see vendor/drupal/ai_best_practices/.agents/SETUP.md#claude-code).</warning>');
    }
}

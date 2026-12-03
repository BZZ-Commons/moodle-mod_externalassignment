<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace mod_externalassignment;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;

/**
 * Checks that every language string the plugin uses is defined (GitHub issues #18, #45, #47).
 *
 * @package   mod_externalassignment
 * @category  test
 * @copyright 2026 Marcel Suter and Kevin Maurizi
 * @author    2026 Marcel Suter <marcel.suter+ea@bzz.ch>
 * @author    2026 Kevin Maurizi <kevin.maurizi@bzz.ch>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[Group('mod_externalassignment')]
#[CoversNothing]
final class lang_strings_test extends \advanced_testcase {
    /**
     * Loads the strings of the English language file.
     * @return array the defined strings
     */
    private function defined_strings(): array {
        $string = [];
        include(__DIR__ . '/../lang/en/externalassignment.php');
        return $string;
    }

    /**
     * Lists the plugin's own source files that may use language strings.
     * @return string[] absolute paths
     */
    private function source_files(): array {
        $root = realpath(__DIR__ . '/..');
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            $path = $file->getPathname();
            $relative = substr($path, strlen($root) + 1);
            if (preg_match('#^(tests|lang|amd/build|node_modules|vendor|\.git)/#', $relative)) {
                continue;
            }
            if (preg_match('/\.(php|mustache)$/', $path) || preg_match('#^amd/src/.*\.js$#', $relative)) {
                $files[$relative] = $path;
            }
        }
        return $files;
    }

    /**
     * Every string requested through get_string(), new lang_string(), {{#str}} or the JS string API
     * must exist in the English language file.
     */
    public function test_all_used_strings_are_defined(): void {
        $defined = $this->defined_strings();
        $component = '(?:mod_)?externalassignment';
        $patterns = [
            "/get_string\(\s*'([\w:]+)'\s*,\s*'$component'/",
            "/new\s+(?:\\\\core\\\\)?lang_string\(\s*'([\w:]+)'\s*,\s*'$component'/",
            "/\{\{#str\}\}\s*([\w:]+)\s*,\s*$component/",
            "/\['([\w:]+)',\s*'$component'/",
        ];
        $missing = [];
        foreach ($this->source_files() as $relative => $path) {
            $content = file_get_contents($path);
            foreach ($patterns as $pattern) {
                preg_match_all($pattern, $content, $matches);
                foreach ($matches[1] as $key) {
                    if (!array_key_exists($key, $defined)) {
                        $missing[] = "$key ($relative)";
                    }
                }
            }
        }
        $this->assertSame([], $missing, 'Undefined language strings: ' . implode(', ', $missing));
    }

    /**
     * Every capability of db/access.php needs its "externalassignment:<name>" string (issue #18).
     */
    public function test_every_capability_has_a_string(): void {
        $capabilities = [];
        include(__DIR__ . '/../db/access.php');
        $this->assertNotEmpty($capabilities);
        $defined = $this->defined_strings();
        foreach (array_keys($capabilities) as $capability) {
            $key = substr($capability, strlen('mod/'));
            $key = str_replace('/', '', $key);
            $this->assertArrayHasKey($key, $defined, "Missing language string for capability $capability");
        }
    }

    /**
     * Capability strings that no capability uses are leftovers (issue #52).
     */
    public function test_no_orphaned_capability_strings(): void {
        $capabilities = [];
        include(__DIR__ . '/../db/access.php');
        $known = array_map(fn($c) => substr($c, strlen('mod/')), array_keys($capabilities));
        foreach (array_keys($this->defined_strings()) as $key) {
            if (preg_match('/^externalassignment:(\w+)$/', $key, $m)) {
                $this->assertContains("externalassignment:{$m[1]}", $known, "Orphaned capability string $key");
            }
        }
    }
}

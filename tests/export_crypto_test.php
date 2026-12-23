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

namespace tool_configkeeper;

use tool_configkeeper\local\export_crypto;
use tool_configkeeper\local\file_exception;

/**
 * Tests for the export encryption.
 *
 * @package    tool_configkeeper
 * @category   test
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_configkeeper\local\export_crypto
 */
final class export_crypto_test extends \basic_testcase {
    public function test_round_trip(): void {
        $blob = export_crypto::encrypt('top secret', 'correct horse', 2000);
        $this->assertSame('top secret', export_crypto::decrypt($blob, 'correct horse'));
    }

    public function test_ciphertext_hides_the_text_and_differs_every_time(): void {
        $a = export_crypto::encrypt('top secret', 'pw', 2000);
        $b = export_crypto::encrypt('top secret', 'pw', 2000);
        $this->assertStringNotContainsString('top secret', json_encode($a));
        $this->assertNotEquals($a['data'], $b['data']);
    }

    public function test_wrong_passphrase_is_refused(): void {
        $blob = export_crypto::encrypt('x', 'right', 2000);
        try {
            export_crypto::decrypt($blob, 'wrong');
            $this->fail('expected an exception');
        } catch (file_exception $e) {
            $this->assertSame('error_wrongpassphrase', $e->getMessage());
        }
    }

    public function test_tampering_is_detected(): void {
        $blob = export_crypto::encrypt('hello world', 'pw', 2000);
        $raw = base64_decode($blob['data']);
        $raw[0] = chr(ord($raw[0]) ^ 1);
        $blob['data'] = base64_encode($raw);
        try {
            export_crypto::decrypt($blob, 'pw');
            $this->fail('expected an exception');
        } catch (file_exception $e) {
            $this->assertSame('error_wrongpassphrase', $e->getMessage());
        }
    }

    public function test_shortened_tag_is_refused(): void {
        $blob = export_crypto::encrypt('hello world', 'pw', 2000);
        $blob['tag'] = base64_encode(substr(base64_decode($blob['tag']), 0, 4));
        $this->expectException(file_exception::class);
        export_crypto::decrypt($blob, 'pw');
    }

    public function test_incomplete_blob_is_refused(): void {
        try {
            export_crypto::decrypt(['cipher' => 'aes-256-gcm'], 'pw');
            $this->fail('expected an exception');
        } catch (file_exception $e) {
            $this->assertSame('error_badsecrets', $e->getMessage());
        }
    }

    public function test_unreasonable_iteration_count_is_refused(): void {
        $blob = export_crypto::encrypt('x', 'pw', 2000);
        $blob['iter'] = 2000001;
        try {
            export_crypto::decrypt($blob, 'pw');
            $this->fail('expected an exception');
        } catch (file_exception $e) {
            $this->assertSame('error_badsecrets', $e->getMessage());
        }
    }
}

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

namespace tool_configkeeper\local;

/**
 * Locks the secrets of an export file with a passphrase.
 *
 * Moodle's own encryption key lives in the data directory of one system, so it is of no use to another
 * system. A passphrase is. The key is derived with PBKDF2-SHA256 and the data is sealed with AES-256-GCM.
 *
 * @package    tool_configkeeper
 * @copyright  2026 Fliega <http://fliega.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class export_crypto {
    /** @var string Cipher. */
    private const CIPHER = 'aes-256-gcm';

    /** @var int PBKDF2 iterations. */
    public const ITERATIONS = 210000;

    /** @var int The most iterations accepted from a file, so that a file cannot keep the server busy for hours. */
    private const MAXITERATIONS = 2000000;

    /**
     * Encrypts text.
     *
     * @param string $plain the text
     * @param string $passphrase the passphrase
     * @param int $iterations key derivation rounds, only tests lower it
     * @return array blob with cipher, kdf, iter, salt, iv, tag and data, all printable
     */
    public static function encrypt(string $plain, string $passphrase, int $iterations = self::ITERATIONS): array {
        $salt = random_bytes(16);
        $iv = random_bytes(12);
        $key = hash_pbkdf2('sha256', $passphrase, $salt, $iterations, 32, true);
        $tag = '';
        $data = openssl_encrypt($plain, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($data === false) {
            throw new file_exception('error_encrypt');
        }
        return [
            'cipher' => self::CIPHER,
            'kdf' => 'pbkdf2-sha256',
            'iter' => $iterations,
            'salt' => base64_encode($salt),
            'iv' => base64_encode($iv),
            'tag' => base64_encode($tag),
            'data' => base64_encode($data),
        ];
    }

    /**
     * Decrypts a blob made by encrypt().
     *
     * @param array $blob the blob
     * @param string $passphrase the passphrase
     * @return string the text
     * @throws file_exception when the passphrase is wrong or the blob was changed
     */
    public static function decrypt(array $blob, string $passphrase): string {
        foreach (['cipher', 'iter', 'salt', 'iv', 'tag', 'data'] as $part) {
            if (!is_scalar($blob[$part] ?? null)) {
                throw new file_exception('error_badsecrets');
            }
        }
        if ($blob['cipher'] !== self::CIPHER || (int) $blob['iter'] < 1000 || (int) $blob['iter'] > self::MAXITERATIONS) {
            throw new file_exception('error_badsecrets');
        }
        // OpenSSL also accepts shortened tags, which are easier to forge.
        $tag = (string) base64_decode($blob['tag']);
        if (strlen($tag) !== 16) {
            throw new file_exception('error_badsecrets');
        }
        $key = hash_pbkdf2('sha256', $passphrase, (string) base64_decode($blob['salt']), (int) $blob['iter'], 32, true);
        $plain = openssl_decrypt(
            (string) base64_decode($blob['data']),
            self::CIPHER,
            $key,
            OPENSSL_RAW_DATA,
            (string) base64_decode($blob['iv']),
            $tag
        );
        if ($plain === false) {
            throw new file_exception('error_wrongpassphrase');
        }
        return $plain;
    }
}

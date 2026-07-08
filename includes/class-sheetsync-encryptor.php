<?php
/**
 * AES-256-GCM (authenticated) encryption for storing sensitive credentials.
 * Uses AUTH_KEY + SECURE_AUTH_KEY from wp-config.php as key material.
 *
 * FIX Security: previously AES-256-CBC with no authentication tag — tampered or corrupted
 * ciphertext decrypted to garbage silently rather than being detected. GCM adds an
 * authentication tag verified on decrypt, so corruption/tampering now fails cleanly instead
 * of producing bit-flipped garbage credentials.
 *
 * FIX Security: a key fingerprint is now stored alongside the ciphertext, so rotating
 * AUTH_KEY/SECURE_AUTH_KEY in wp-config.php (a normal WP hardening step) — which previously
 * made stored credentials permanently and *silently* undecryptable, indistinguishable from
 * "never configured" — is now logged distinctly as a key mismatch.
 *
 * Backward compatible: decrypt() still understands the legacy AES-256-CBC format (no magic
 * prefix, no auth tag, no fingerprint) written before this fix, so already-stored credentials
 * keep working after upgrade. They migrate to the new format the next time they're re-saved
 * (e.g. next OAuth reconnect).
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'SheetSync_Encryptor' ) ) :

class SheetSync_Encryptor {

    /**
     * 8-byte magic prefix identifying the new GCM format. Long enough (2^-64 collision
     * odds) that a legacy CBC ciphertext's random IV bytes can never be mistaken for it —
     * a 1-byte version flag would have had a real (~1/256) chance of a false match against
     * existing stored data.
     */
    private const FORMAT_MAGIC     = "SSENCv2\x00";
    private const FINGERPRINT_LEN  = 4;
    private const GCM_IV_LEN       = 12;
    private const GCM_TAG_LEN      = 16;

    private static function get_key(): string {
        // Both keys must be defined — throw rather than fall back to a known weak key.
        // An attacker who knows the fallback string could decrypt stored Google credentials.
        if ( ! defined( 'AUTH_KEY' ) || ! defined( 'SECURE_AUTH_KEY' ) ) {
            throw new RuntimeException(
                'WordPress security keys (AUTH_KEY, SECURE_AUTH_KEY) are not configured. Cannot encrypt credentials.'
            );
        }
        return hash( 'sha256', AUTH_KEY . SECURE_AUTH_KEY, true );
    }

    /**
     * Short, non-reversible fingerprint of the current key — lets decrypt() tell "the key
     * changed" apart from "the data is corrupt", instead of both silently returning ''.
     */
    private static function key_fingerprint( string $key ): string {
        return substr( hash( 'sha256', $key, true ), 0, self::FINGERPRINT_LEN );
    }

    /**
     * Encrypt a string. Returns base64-encoded magic + fingerprint + IV + auth tag + ciphertext.
     */
    public static function encrypt( string $data ): string {
        if ( empty( $data ) ) return '';

        $key = self::get_key();
        $iv  = random_bytes( self::GCM_IV_LEN );
        $tag = '';
        $ciphertext = openssl_encrypt( $data, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, '', self::GCM_TAG_LEN );

        if ( $ciphertext === false ) {
            return '';
        }

        return base64_encode( self::FORMAT_MAGIC . self::key_fingerprint( $key ) . $iv . $tag . $ciphertext );
    }

    /**
     * Decrypt a previously encrypted string.
     */
    public static function decrypt( string $data ): string {
        if ( empty( $data ) ) return '';

        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- used for AES-256 decryption, not obfuscation
        $raw = base64_decode( $data, true );
        if ( $raw === false ) return '';

        $key = self::get_key();

        if ( strlen( $raw ) >= strlen( self::FORMAT_MAGIC )
            && hash_equals( self::FORMAT_MAGIC, substr( $raw, 0, strlen( self::FORMAT_MAGIC ) ) ) ) {
            return self::decrypt_gcm( $raw, $key );
        }

        return self::decrypt_legacy_cbc( $raw, $key );
    }

    private static function decrypt_gcm( string $raw, string $key ): string {
        $magic_len  = strlen( self::FORMAT_MAGIC );
        $header_len = $magic_len + self::FINGERPRINT_LEN + self::GCM_IV_LEN + self::GCM_TAG_LEN;
        if ( strlen( $raw ) < $header_len ) {
            return '';
        }

        $offset      = $magic_len;
        $fingerprint = substr( $raw, $offset, self::FINGERPRINT_LEN );
        $offset     += self::FINGERPRINT_LEN;
        $iv          = substr( $raw, $offset, self::GCM_IV_LEN );
        $offset     += self::GCM_IV_LEN;
        $tag         = substr( $raw, $offset, self::GCM_TAG_LEN );
        $offset     += self::GCM_TAG_LEN;
        $ciphertext  = substr( $raw, $offset );

        if ( ! hash_equals( self::key_fingerprint( $key ), $fingerprint ) ) {
            if ( class_exists( 'SheetSync_Logger', false ) ) {
                SheetSync_Logger::error(
                    'SheetSync: stored credential key fingerprint mismatch — AUTH_KEY/SECURE_AUTH_KEY may have changed. Reconnect Google to restore access.'
                );
            }
            return '';
        }

        $decrypted = openssl_decrypt( $ciphertext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );
        return $decrypted !== false ? $decrypted : '';
    }

    /**
     * Legacy format written before this fix: raw 16-byte IV + AES-256-CBC ciphertext, no
     * magic prefix, no fingerprint, no auth tag.
     */
    private static function decrypt_legacy_cbc( string $raw, string $key ): string {
        if ( strlen( $raw ) < 16 ) return '';

        $iv         = substr( $raw, 0, 16 );
        $ciphertext = substr( $raw, 16 );
        $decrypted  = openssl_decrypt( $ciphertext, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );

        return $decrypted !== false ? $decrypted : '';
    }

    /**
     * Check if a string looks like it's already encrypted by us (either format).
     */
    public static function is_encrypted( string $data ): bool {
        if ( empty( $data ) ) return false;
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- used to detect AES-256 ciphertext, not obfuscation
        $decoded = base64_decode( $data, true );
        return $decoded !== false && strlen( $decoded ) > 16;
    }
}

endif; // class_exists SheetSync_Encryptor

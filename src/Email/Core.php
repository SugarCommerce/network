<?php
/**
 * Core Email Trait
 *
 * Properties, constructor, factory methods, and basic getters for the Email class.
 *
 * @package     SugarCommerce\Network
 * @subpackage Email
 * @copyright   Copyright (c) 2025, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      ArrayPress
 */

declare( strict_types=1 );

namespace SugarCommerce\Network\Email;

use InvalidArgumentException;

/**
 * Provides core properties, construction, and basic accessors.
 *
 * @since 1.0.0
 */
trait Core {

	/**
	 * The original email string.
	 *
	 * @var string
	 */
	private string $original;

	/**
	 * The normalized (lowercased, trimmed) email.
	 *
	 * @var string
	 */
	private string $normalized;

	/**
	 * The local part (before @).
	 *
	 * @var string
	 */
	private string $local;

	/**
	 * The domain part (after @).
	 *
	 * @var string
	 */
	private string $domain;

	/**
	 * The TLD.
	 *
	 * @var string
	 */
	private string $tld;

	/**
	 * Whether the email is valid.
	 *
	 * @var bool
	 */
	private bool $valid;

	/**
	 * Create a new Email instance.
	 *
	 * @param string $email The email address.
	 *
	 * @throws InvalidArgumentException If email is empty.
	 * @since 1.0.0
	 */
	public function __construct( string $email ) {
		$email = trim( $email );

		if ( $email === '' ) {
			throw new InvalidArgumentException( 'Email address cannot be empty.' );
		}

		$this->original = $email;
		$this->valid    = self::validate_email( $email );

		if ( $this->valid ) {
			$this->normalized = strtolower( $email );
			[ $this->local, $this->domain ] = explode( '@', $this->normalized );
			$this->tld = self::extract_tld( $this->domain );
		} else {
			$this->normalized = $email;
			$this->local      = '';
			$this->domain     = '';
			$this->tld        = '';
		}
	}

	/**
	 * Parse an email and return an Email instance or null if invalid.
	 *
	 * @param string $email The email address.
	 *
	 * @return static|null Email instance or null if invalid.
	 * @since 1.0.0
	 */
	public static function parse( string $email ): ?static {
		try {
			$instance = new self( $email );

			return $instance->valid() ? $instance : null;
		} catch ( InvalidArgumentException $e ) {
			return null;
		}
	}


	/**
	 * Get the original email string.
	 *
	 * @return string The original email.
	 * @since 1.0.0
	 */
	public function original(): string {
		return $this->original;
	}

	/**
	 * Get the normalized email (lowercase, trimmed).
	 *
	 * @return string The normalized email.
	 * @since 1.0.0
	 */
	public function normalized(): string {
		return $this->normalized;
	}

	/**
	 * Get the local part (before @).
	 *
	 * @return string The local part.
	 * @since 1.0.0
	 */
	public function local(): string {
		return $this->local;
	}

	/**
	 * Get the domain part (after @).
	 *
	 * @return string The domain.
	 * @since 1.0.0
	 */
	public function domain(): string {
		return $this->domain;
	}

	/**
	 * Get the TLD.
	 *
	 * @return string The TLD.
	 * @since 1.0.0
	 */
	public function tld(): string {
		return $this->tld;
	}

	/**
	 * Get the base local part (without subaddress).
	 *
	 * @return string The base local part.
	 * @since 1.0.0
	 */
	public function base_local(): string {
		return explode( '+', $this->local )[0];
	}

	/**
	 * Get the base email address (without subaddress).
	 *
	 * @return string The base email.
	 * @since 1.0.0
	 */
	public function base_address(): string {
		if ( ! $this->valid ) {
			return '';
		}

		return $this->base_local() . '@' . $this->domain;
	}

	/**
	 * Get the subaddress (tag after +).
	 *
	 * @return string|null The subaddress or null if none.
	 * @since 1.0.0
	 */
	public function subaddress(): ?string {
		if ( ! $this->is_subaddressed() ) {
			return null;
		}

		$parts = explode( '+', $this->local, 2 );

		return $parts[1] ?? null;
	}


	/**
	 * Count digits in the local part.
	 *
	 * @return int Number of digits.
	 * @since 1.0.0
	 */
	public function digit_count(): int {
		return (int) preg_match_all( '/\d/', $this->local );
	}

	/**
	 * Check if the email is valid.
	 *
	 * @return bool True if valid.
	 * @since 1.0.0
	 */
	public function valid(): bool {
		return $this->valid;
	}

	/**
	 * Whether a string is an address mail can actually be sent to.
	 *
	 * WordPress's is_email() first, then the rules it leaves out: at most
	 * 254 characters, a name of at most 64, no dot at either end of the
	 * name or two in a row, a top-level domain of two letters or more, and
	 * no whitespace anywhere -- is_email() lets a name ending in a line
	 * break through. Surrounding whitespace is ignored, as a form field's
	 * would be.
	 *
	 * Stricter than {@see self::parse()}, which keeps is_email()'s answer
	 * so an address WordPress already stored is still read back. Use this
	 * one at the door, where an address is about to be accepted:
	 *
	 *     Email::is_valid( 'pat@example.com' );    // true
	 *     Email::is_valid( 'pat.@example.com' );   // false -- is_email() says yes
	 *     Email::is_valid( 'pat@example.123' );    // false -- no such top-level domain
	 *
	 * @since 1.0.0
	 *
	 * @param string $email The address.
	 *
	 * @return bool True when it is one.
	 */
	public static function is_valid( string $email ): bool {
		$email = trim( $email );

		if ( strlen( $email ) > 254 || preg_match( '/\s/', $email ) || false === is_email( $email ) ) {
			return false;
		}

		[ $local, $domain ] = explode( '@', $email, 2 );

		if ( strlen( $local ) > 64 || str_starts_with( $local, '.' ) || str_ends_with( $local, '.' ) || str_contains( $local, '..' ) ) {
			return false;
		}

		$tld = substr( (string) strrchr( $domain, '.' ), 1 );

		return strlen( $tld ) >= 2 && ctype_alpha( $tld );
	}

	/**
	 * Validate an email address.
	 *
	 * @param string $email The email to validate.
	 *
	 * @return bool True if valid.
	 * @since 1.0.0
	 */
	protected static function validate_email( string $email ): bool {
		return false !== is_email( $email );
	}
}

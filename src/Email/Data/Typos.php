<?php
/**
 * Domain Typo Data
 *
 * Common domain typos mapped to their correct domains.
 *
 * @package     SugarCommerce\Network
 * @subpackage  Data
 * @copyright   Copyright (c) 2025, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      ArrayPress
 */

declare( strict_types=1 );

namespace SugarCommerce\Network\Email\Data;

/**
 * Domain typo correction mappings.
 *
 * @since 1.0.0
 */
final class Typos {

	/**
	 * Common domain typos mapped to their corrections.
	 */
	public const array CORRECTIONS = [
		// Gmail typos
		'gmial.com'      => 'gmail.com',
		'gmali.com'      => 'gmail.com',
		'gmai.com'       => 'gmail.com',
		'gmail.co'       => 'gmail.com',
		'gmal.com'       => 'gmail.com',
		'gnail.com'      => 'gmail.com',
		'gmaill.com'     => 'gmail.com',
		'gamil.com'      => 'gmail.com',
		'gmailc.om'      => 'gmail.com',
		'gmail.cm'       => 'gmail.com',
		'gmail.om'       => 'gmail.com',
		'gmail.cim'      => 'gmail.com',
		'gmail.con'      => 'gmail.com',
		'gmaik.com'      => 'gmail.com',
		'gmsil.com'      => 'gmail.com',
		'gmeil.com'      => 'gmail.com',
		'fmail.com'      => 'gmail.com',
		'hmail.com'      => 'gmail.com',

		// Yahoo typos
		'yaho.com'       => 'yahoo.com',
		'yahooo.com'     => 'yahoo.com',
		'yhoo.com'       => 'yahoo.com',
		'yahho.com'      => 'yahoo.com',
		'yhaoo.com'      => 'yahoo.com',
		'yaoo.com'       => 'yahoo.com',
		'yahoo.co'       => 'yahoo.com',
		'yahoo.cm'       => 'yahoo.com',
		'yahoo.con'      => 'yahoo.com',
		'tahoo.com'      => 'yahoo.com',
		'uahoo.com'      => 'yahoo.com',

		// Hotmail typos
		'hotmal.com'     => 'hotmail.com',
		'hotmai.com'     => 'hotmail.com',
		'hotmial.com'    => 'hotmail.com',
		'hotamil.com'    => 'hotmail.com',
		'hotmali.com'    => 'hotmail.com',
		'hotmaill.com'   => 'hotmail.com',
		'hotmil.com'     => 'hotmail.com',
		'hotmail.co'     => 'hotmail.com',
		'hotmail.cm'     => 'hotmail.com',
		'hotmail.con'    => 'hotmail.com',
		'hitmail.com'    => 'hotmail.com',
		'hotnail.com'    => 'hotmail.com',
		'homail.com'     => 'hotmail.com',

		// Outlook typos
		'outlok.com'     => 'outlook.com',
		'outloo.com'     => 'outlook.com',
		'outlool.com'    => 'outlook.com',
		'outloook.com'   => 'outlook.com',
		'outluk.com'     => 'outlook.com',
		'outllok.com'    => 'outlook.com',
		'outlook.co'     => 'outlook.com',
		'outlook.cm'     => 'outlook.com',
		'outlook.con'    => 'outlook.com',
		'putlook.com'    => 'outlook.com',
		'outoolk.com'    => 'outlook.com',

		// iCloud typos
		'iclod.com'      => 'icloud.com',
		'icoud.com'      => 'icloud.com',
		'icloud.co'      => 'icloud.com',
		'icloud.cm'      => 'icloud.com',
		'icloud.con'     => 'icloud.com',
		'icluod.com'     => 'icloud.com',
		'iclould.com'    => 'icloud.com',

		// AOL typos
		'aol.co'         => 'aol.com',
		'aol.cm'         => 'aol.com',
		'aol.con'        => 'aol.com',
		'aoll.com'       => 'aol.com',
		'ao.com'         => 'aol.com',

		// Protonmail typos
		'protonmal.com'  => 'protonmail.com',
		'protonmai.com'  => 'protonmail.com',
		'protonmail.co'  => 'protonmail.com',
		'protonmail.cm'  => 'protonmail.com',
		'protonmail.con' => 'protonmail.com',
		'protonmial.com' => 'protonmail.com',
		'protnmail.com'  => 'protonmail.com',

		// Live typos
		'live.co'        => 'live.com',
		'live.cm'        => 'live.com',
		'live.con'       => 'live.com',
		'liv.com'        => 'live.com',
		'livee.com'      => 'live.com',
	];
}

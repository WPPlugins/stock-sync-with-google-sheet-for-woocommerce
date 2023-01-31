<?php

namespace Composer;

use Composer\Semver\VersionParser;






class InstalledVersions {

	private static $installed = [
		'root' =>
		[
			'pretty_version' => 'dev-develop',
			'version' => 'dev-develop',
			'aliases' =>
			[],
			'reference' => '029db23f55073083d28e979d5bddbd96b75db1a2',
			'name' => 'jafran/includes',
		],
		'versions' =>
		[
			'firebase/php-jwt' =>
			[
				'pretty_version' => 'v6.3.0',
				'version' => '6.3.0.0',
				'aliases' =>
				[],
				'reference' => '018dfc4e1da92ad8a1b90adc4893f476a3b41cb8',
			],
			'google/apiclient' =>
			[
				'pretty_version' => 'v2.12.6',
				'version' => '2.12.6.0',
				'aliases' =>
				[],
				'reference' => 'f92aa126903a9e2da5bd41a280d9633cb249e79e',
			],
			'google/apiclient-services' =>
			[
				'pretty_version' => 'v0.263.0',
				'version' => '0.263.0.0',
				'aliases' =>
				[],
				'reference' => '9264fe481e87d9f203ebb97933a71e09e66d93ed',
			],
			'google/auth' =>
			[
				'pretty_version' => 'v1.21.1',
				'version' => '1.21.1.0',
				'aliases' =>
				[],
				'reference' => 'aa3b9ca29258ac6347ce3c8937a2418c5d78f840',
			],
			'guzzlehttp/guzzle' =>
			[
				'pretty_version' => '7.4.5',
				'version' => '7.4.5.0',
				'aliases' =>
				[],
				'reference' => '1dd98b0564cb3f6bd16ce683cb755f94c10fbd82',
			],
			'guzzlehttp/promises' =>
			[
				'pretty_version' => '1.5.1',
				'version' => '1.5.1.0',
				'aliases' =>
				[],
				'reference' => 'fe752aedc9fd8fcca3fe7ad05d419d32998a06da',
			],
			'guzzlehttp/psr7' =>
			[
				'pretty_version' => '2.4.0',
				'version' => '2.4.0.0',
				'aliases' =>
				[],
				'reference' => '13388f00956b1503577598873fffb5ae994b5737',
			],
			'jafran/includes' =>
			[
				'pretty_version' => 'dev-develop',
				'version' => 'dev-develop',
				'aliases' =>
				[],
				'reference' => '029db23f55073083d28e979d5bddbd96b75db1a2',
			],
			'monolog/monolog' =>
			[
				'pretty_version' => '2.8.0',
				'version' => '2.8.0.0',
				'aliases' =>
				[],
				'reference' => '720488632c590286b88b80e62aa3d3d551ad4a50',
			],
			'paragonie/constant_time_encoding' =>
			[
				'pretty_version' => 'v2.6.3',
				'version' => '2.6.3.0',
				'aliases' =>
				[],
				'reference' => '58c3f47f650c94ec05a151692652a868995d2938',
			],
			'paragonie/random_compat' =>
			[
				'pretty_version' => 'v9.99.100',
				'version' => '9.99.100.0',
				'aliases' =>
				[],
				'reference' => '996434e5492cb4c3edcb9168db6fbb1359ef965a',
			],
			'phpseclib/phpseclib' =>
			[
				'pretty_version' => '3.0.14',
				'version' => '3.0.14.0',
				'aliases' =>
				[],
				'reference' => '2f0b7af658cbea265cbb4a791d6c29a6613f98ef',
			],
			'psr/cache' =>
			[
				'pretty_version' => '1.0.1',
				'version' => '1.0.1.0',
				'aliases' =>
				[],
				'reference' => 'd11b50ad223250cf17b86e38383413f5a6764bf8',
			],
			'psr/http-client' =>
			[
				'pretty_version' => '1.0.1',
				'version' => '1.0.1.0',
				'aliases' =>
				[],
				'reference' => '2dfb5f6c5eff0e91e20e913f8c5452ed95b86621',
			],
			'psr/http-client-implementation' =>
			[
				'provided' =>
				[
					0 => '1.0',
				],
			],
			'psr/http-factory' =>
			[
				'pretty_version' => '1.0.1',
				'version' => '1.0.1.0',
				'aliases' =>
				[],
				'reference' => '12ac7fcd07e5b077433f5f2bee95b3a771bf61be',
			],
			'psr/http-factory-implementation' =>
			[
				'provided' =>
				[
					0 => '1.0',
				],
			],
			'psr/http-message' =>
			[
				'pretty_version' => '1.0.1',
				'version' => '1.0.1.0',
				'aliases' =>
				[],
				'reference' => 'f6561bf28d520154e4b0ec72be95418abe6d9363',
			],
			'psr/http-message-implementation' =>
			[
				'provided' =>
				[
					0 => '1.0',
				],
			],
			'psr/log' =>
			[
				'pretty_version' => '1.1.4',
				'version' => '1.1.4.0',
				'aliases' =>
				[],
				'reference' => 'd49695b909c3b7628b6289db5479a1c204601f11',
			],
			'psr/log-implementation' =>
			[
				'provided' =>
				[
					0 => '1.0.0 || 2.0.0 || 3.0.0',
				],
			],
			'ralouphie/getallheaders' =>
			[
				'pretty_version' => '3.0.3',
				'version' => '3.0.3.0',
				'aliases' =>
				[],
				'reference' => '120b605dfeb996808c31b6477290a714d356e822',
			],
			'symfony/deprecation-contracts' =>
			[
				'pretty_version' => 'v2.5.2',
				'version' => '2.5.2.0',
				'aliases' =>
				[],
				'reference' => 'e8b495ea28c1d97b5e0c121748d6f9b53d075c66',
			],
		],
	];







	public static function getInstalledPackages() {
		return array_keys(self::$installed['versions']);
	}









	public static function isInstalled( $packageName ) {
		return isset(self::$installed['versions'][ $packageName ]);
	}














	public static function satisfies( VersionParser $parser, $packageName, $constraint ) {
		$constraint = $parser->parseConstraints($constraint);
		$provided = $parser->parseConstraints(self::getVersionRanges($packageName));

		return $provided->matches($constraint);
	}










	public static function getVersionRanges( $packageName ) {
		if ( ! isset(self::$installed['versions'][ $packageName ]) ) {
			throw new \OutOfBoundsException('Package "' . $packageName . '" is not installed');
		}

		$ranges = [];
		if ( isset(self::$installed['versions'][ $packageName ]['pretty_version']) ) {
			$ranges[] = self::$installed['versions'][ $packageName ]['pretty_version'];
		}
		if ( array_key_exists('aliases', self::$installed['versions'][ $packageName ]) ) {
			$ranges = array_merge($ranges, self::$installed['versions'][ $packageName ]['aliases']);
		}
		if ( array_key_exists('replaced', self::$installed['versions'][ $packageName ]) ) {
			$ranges = array_merge($ranges, self::$installed['versions'][ $packageName ]['replaced']);
		}
		if ( array_key_exists('provided', self::$installed['versions'][ $packageName ]) ) {
			$ranges = array_merge($ranges, self::$installed['versions'][ $packageName ]['provided']);
		}

		return implode(' || ', $ranges);
	}





	public static function getVersion( $packageName ) {
		if ( ! isset(self::$installed['versions'][ $packageName ]) ) {
			throw new \OutOfBoundsException('Package "' . $packageName . '" is not installed');
		}

		if ( ! isset(self::$installed['versions'][ $packageName ]['version']) ) {
			return null;
		}

		return self::$installed['versions'][ $packageName ]['version'];
	}





	public static function getPrettyVersion( $packageName ) {
		if ( ! isset(self::$installed['versions'][ $packageName ]) ) {
			throw new \OutOfBoundsException('Package "' . $packageName . '" is not installed');
		}

		if ( ! isset(self::$installed['versions'][ $packageName ]['pretty_version']) ) {
			return null;
		}

		return self::$installed['versions'][ $packageName ]['pretty_version'];
	}





	public static function getReference( $packageName ) {
		if ( ! isset(self::$installed['versions'][ $packageName ]) ) {
			throw new \OutOfBoundsException('Package "' . $packageName . '" is not installed');
		}

		if ( ! isset(self::$installed['versions'][ $packageName ]['reference']) ) {
			return null;
		}

		return self::$installed['versions'][ $packageName ]['reference'];
	}





	public static function getRootPackage() {
		return self::$installed['root'];
	}







	public static function getRawData() {
		return self::$installed;
	}



















	public static function reload( $data ) {
		self::$installed = $data;
	}
}

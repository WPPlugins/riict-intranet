<?php
/**
 * RIICT Intranet – IMAP client, MIME parser and password encryption.
 *
 * A small IMAP4rev1 client over a TLS socket. It does not need the PHP
 * imap extension (missing on many hosts and no longer part of PHP 8.4).
 * Only the commands the mail client needs are implemented: LOGIN, LIST,
 * STATUS, SELECT, UID SEARCH, UID FETCH, UID STORE, UID COPY/MOVE,
 * EXPUNGE, APPEND, CREATE, LOGOUT.
 *
 * @package RIICT_Intranet
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ==================================================================
 * Password encryption (libsodium, key derived from the WordPress salts)
 * ================================================================== */

/**
 * Secret key for the mail passwords.
 *
 * @return string 32 bytes.
 */
function riict_mail_key() {
	return hash( 'sha256', wp_salt( 'secure_auth' ) . '|riict-mail', true );
}

/**
 * Encrypts a password.
 *
 * @param string $plain Password.
 * @return string base64
 */
function riict_mail_encrypt( $plain ) {
	$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
	return base64_encode( $nonce . sodium_crypto_secretbox( (string) $plain, $nonce, riict_mail_key() ) );
}

/**
 * Decrypts a password ('' if it cannot be decrypted, e.g. after the salts changed).
 *
 * @param string $stored base64 from riict_mail_encrypt().
 * @return string
 */
function riict_mail_decrypt( $stored ) {
	$raw = base64_decode( (string) $stored, true );
	if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
		return '';
	}
	$plain = sodium_crypto_secretbox_open(
		substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
		substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
		riict_mail_key()
	);
	return false === $plain ? '' : $plain;
}

/* ==================================================================
 * IMAP client
 * ================================================================== */

/**
 * Error of the IMAP connection.
 */
class Riict_Imap_Exception extends Exception {}

/**
 * Minimal IMAP client.
 */
class Riict_Imap {

	/**
	 * Socket.
	 *
	 * @var resource|null
	 */
	private $sock = null;

	/**
	 * Tag counter.
	 *
	 * @var int
	 */
	private $tag = 0;

	/**
	 * Capabilities of the server (upper case).
	 *
	 * @var string[]
	 */
	public $caps = array();

	/**
	 * Selected mailbox (UTF-8 name).
	 *
	 * @var string
	 */
	public $selected = '';

	/**
	 * Connects to the server.
	 *
	 * @param string $host     Host name.
	 * @param int    $port     Port.
	 * @param string $security ssl | starttls | none.
	 * @param bool   $verify   Verify the TLS certificate.
	 * @param int    $timeout  Seconds.
	 * @throws Riict_Imap_Exception When the connection fails.
	 */
	public function connect( $host, $port, $security = 'ssl', $verify = true, $timeout = 20 ) {
		$ctx = stream_context_create(
			array(
				'ssl' => array(
					'verify_peer'      => $verify,
					'verify_peer_name' => $verify,
					'allow_self_signed' => ! $verify,
					'SNI_enabled'      => true,
					'peer_name'        => $host,
				),
			)
		);
		$scheme = 'ssl' === $security ? 'ssl://' : 'tcp://';
		$errno  = 0;
		$errstr = '';
		$this->sock = @stream_socket_client( $scheme . $host . ':' . (int) $port, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $ctx ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- the error is reported below.
		if ( ! $this->sock ) {
			/* translators: 1: host, 2: error message */
			throw new Riict_Imap_Exception( esc_html( sprintf( __( 'Cannot connect to %1$s (%2$s).', 'riict-intranet' ), $host, $errstr ) ) );
		}
		stream_set_timeout( $this->sock, $timeout );
		$greeting = $this->read_line();
		if ( 0 !== strpos( $greeting, '* OK' ) && 0 !== strpos( $greeting, '* PREAUTH' ) ) {
			throw new Riict_Imap_Exception( esc_html( __( 'The mail server did not answer as an IMAP server.', 'riict-intranet' ) ) );
		}
		$this->capability();
		if ( 'starttls' === $security ) {
			$this->command( 'STARTTLS' );
			if ( ! stream_socket_enable_crypto( $this->sock, true, STREAM_CRYPTO_METHOD_TLS_CLIENT ) ) {
				throw new Riict_Imap_Exception( esc_html( __( 'STARTTLS failed.', 'riict-intranet' ) ) );
			}
			$this->capability();
		}
	}

	/**
	 * Reads the capabilities.
	 */
	public function capability() {
		$res = $this->command( 'CAPABILITY' );
		foreach ( $res['untagged'] as $u ) {
			if ( isset( $u[0] ) && is_string( $u[0] ) && 'CAPABILITY' === strtoupper( $u[0] ) ) {
				$this->caps = array_map( 'strtoupper', array_filter( array_slice( $u, 1 ), 'is_string' ) );
			}
		}
	}

	/**
	 * Has the server a capability?
	 *
	 * @param string $cap e.g. MOVE.
	 * @return bool
	 */
	public function has( $cap ) {
		return in_array( strtoupper( $cap ), $this->caps, true );
	}

	/**
	 * Logs in.
	 *
	 * @param string $user User.
	 * @param string $pass Password.
	 * @throws Riict_Imap_Exception When the login fails.
	 */
	public function login( $user, $pass ) {
		try {
			$this->command( 'LOGIN ' . $this->quote( $user ) . ' ' . $this->quote( $pass ) );
		} catch ( Riict_Imap_Exception $e ) {
			throw new Riict_Imap_Exception( esc_html( __( 'Login failed. Please check the e-mail address and the password.', 'riict-intranet' ) ) );
		}
		$this->capability();
	}

	/**
	 * Logs out and closes the connection.
	 */
	public function logout() {
		if ( $this->sock ) {
			try {
				$this->command( 'LOGOUT' );
			} catch ( Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- closing anyway.
			}
			fclose( $this->sock ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- network socket, not a file.
			$this->sock = null;
		}
	}

	/* ---------- folders ---------- */

	/**
	 * All folders.
	 *
	 * @return array[] name (UTF-8), raw, delim, flags (lower case), special (inbox|sent|trash|drafts|junk|archive|'')
	 */
	public function folders() {
		$res = $this->command( 'LIST "" "*"' );
		$out = array();
		foreach ( $res['untagged'] as $u ) {
			if ( ! isset( $u[0] ) || 'LIST' !== strtoupper( (string) $u[0] ) || ! isset( $u[3] ) ) {
				continue;
			}
			$flags = array_map( 'strtolower', is_array( $u[1] ) ? $u[1] : array() );
			if ( in_array( '\\noselect', $flags, true ) || in_array( '\\nonexistent', $flags, true ) ) {
				continue;
			}
			$raw     = (string) $u[3];
			$name    = self::decode_folder( $raw );
			$special = '';
			foreach ( array( 'sent', 'trash', 'drafts', 'junk', 'archive' ) as $s ) {
				if ( in_array( '\\' . $s, $flags, true ) ) {
					$special = $s;
				}
			}
			if ( 'INBOX' === strtoupper( $raw ) ) {
				$special = 'inbox';
			}
			$out[] = array(
				'name'    => $name,
				'raw'     => $raw,
				'delim'   => is_string( $u[2] ) ? $u[2] : '/',
				'flags'   => $flags,
				'special' => $special,
			);
		}
		// Servers without SPECIAL-USE: guess by name.
		$guess = array(
			'sent'    => '/^(sent|gesendet|gesendete|sent items|sent messages|gesendete objekte|gesendete elemente)$/i',
			'trash'   => '/^(trash|papierkorb|deleted|deleted items|deleted messages|gelöschte elemente|gelöschte objekte)$/iu',
			'drafts'  => '/^(drafts|entwürfe|entwurf)$/iu',
			'junk'    => '/^(junk|spam|junk e-mail|junk-e-mail)$/i',
			'archive' => '/^(archive|archiv)$/i',
		);
		foreach ( $guess as $special => $re ) {
			$has = false;
			foreach ( $out as $f ) {
				if ( $f['special'] === $special ) {
					$has = true;
				}
			}
			if ( $has ) {
				continue;
			}
			foreach ( $out as $i => $f ) {
				$leaf = $f['name'];
				if ( $f['delim'] && false !== strrpos( $leaf, $f['delim'] ) ) {
					$leaf = substr( $leaf, strrpos( $leaf, $f['delim'] ) + 1 );
				}
				if ( '' === $f['special'] && preg_match( $re, $leaf ) ) {
					$out[ $i ]['special'] = $special;
					break;
				}
			}
		}
		return $out;
	}

	/**
	 * Number of messages and unread messages of a folder.
	 *
	 * @param string $folder UTF-8 name.
	 * @return array messages, unseen
	 */
	public function status( $folder ) {
		$res = $this->command( 'STATUS ' . $this->quote( self::encode_folder( $folder ) ) . ' (MESSAGES UNSEEN)' );
		$out = array( 'messages' => 0, 'unseen' => 0 );
		foreach ( $res['untagged'] as $u ) {
			if ( isset( $u[0] ) && 'STATUS' === strtoupper( (string) $u[0] ) && isset( $u[2] ) && is_array( $u[2] ) ) {
				for ( $i = 0; $i + 1 < count( $u[2] ); $i += 2 ) {
					$out[ strtolower( (string) $u[2][ $i ] ) ] = (int) $u[2][ $i + 1 ];
				}
			}
		}
		return $out;
	}

	/**
	 * Creates a folder.
	 *
	 * @param string $folder UTF-8 name.
	 */
	public function create( $folder ) {
		$this->command( 'CREATE ' . $this->quote( self::encode_folder( $folder ) ) );
	}

	/**
	 * Selects a folder.
	 *
	 * @param string $folder   UTF-8 name.
	 * @param bool   $readonly EXAMINE instead of SELECT.
	 * @return int Number of messages.
	 */
	public function select( $folder, $readonly = false ) {
		$res    = $this->command( ( $readonly ? 'EXAMINE ' : 'SELECT ' ) . $this->quote( self::encode_folder( $folder ) ) );
		$exists = 0;
		foreach ( $res['untagged'] as $u ) {
			if ( isset( $u[1] ) && is_string( $u[1] ) && 'EXISTS' === strtoupper( $u[1] ) ) {
				$exists = (int) $u[0];
			}
		}
		$this->selected = $folder;
		return $exists;
	}

	/* ---------- messages ---------- */

	/**
	 * UIDs of the selected folder, newest first.
	 *
	 * The search covers subject, sender, recipient and the message text (BODY).
	 *
	 * @param string $query       Search text ('' = all).
	 * @param bool   $unread_only Restrict to unseen messages.
	 * @return int[]
	 */
	public function search( $query = '', $unread_only = false ) {
		$criteria = 'ALL';
		$query    = trim( (string) $query );
		if ( '' !== $query ) {
			$q        = $this->quote( $query );
			$criteria = 'OR OR OR SUBJECT ' . $q . ' FROM ' . $q . ' TO ' . $q . ' BODY ' . $q;
		}
		if ( $unread_only ) {
			$criteria = 'ALL' === $criteria ? 'UNSEEN' : $criteria . ' UNSEEN';
		}
		return $this->search_uids( $criteria );
	}

	/**
	 * UIDs of messages with the given Message-ID in the selected folder.
	 *
	 * Used to find messages again after an IMAP move changed their UIDs.
	 *
	 * @param string $msgid Message-ID header value.
	 * @return int[]
	 */
	public function search_message_id( $msgid ) {
		return $this->search_header( 'Message-ID', $msgid );
	}

	/**
	 * UIDs of messages whose given header matches (in the selected folder).
	 *
	 * Used to find drafts again that were saved by the intranet.
	 *
	 * @param string $name  Header name (e.g. Message-ID).
	 * @param string $value Header value.
	 * @return int[]
	 */
	public function search_header( $name, $value ) {
		$name  = preg_replace( '/[^A-Za-z0-9-]/', '', (string) $name );
		$value = trim( (string) $value );
		if ( '' === $name || '' === $value ) {
			return array();
		}
		return $this->search_uids( 'HEADER ' . $name . ' ' . $this->quote( $value ) );
	}

	/**
	 * UIDs of messages that arrived since the given time, newest first.
	 *
	 * @param int $ts Unix timestamp.
	 * @return int[]
	 */
	public function search_since( $ts ) {
		$ts = (int) $ts;
		return $this->search_uids( 'SINCE ' . gmdate( 'j-M-Y', $ts > 0 ? $ts : time() ) );
	}

	/**
	 * UIDs of unseen messages in the selected folder, newest first.
	 *
	 * Used for the "new mails" block in the account card. It never changes
	 * flags: the folder is selected read-only by the caller.
	 *
	 * @return int[]
	 */
	public function search_unseen() {
		return $this->search_uids( 'UNSEEN' );
	}

	/**
	 * Runs a UID SEARCH command and returns the UIDs, newest first.
	 *
	 * @param string $criteria IMAP search criteria.
	 * @return int[]
	 */
	private function search_uids( $criteria ) {
		$prefix = preg_match( '/[^\x20-\x7e]/', (string) $criteria ) ? 'UID SEARCH CHARSET UTF-8 ' : 'UID SEARCH ';
		$res    = $this->command( $prefix . $criteria );
		$uids   = array();
		foreach ( $res['untagged'] as $u ) {
			if ( isset( $u[0] ) && 'SEARCH' === strtoupper( (string) $u[0] ) ) {
				foreach ( array_slice( $u, 1 ) as $n ) {
					if ( is_numeric( $n ) ) {
						$uids[] = (int) $n;
					}
				}
			}
		}
		rsort( $uids );
		return $uids;
	}

	/**
	 * Overview data of messages (for the list).
	 *
	 * @param int[] $uids UIDs.
	 * @return array[] uid => array
	 */
	public function overview( $uids ) {
		if ( ! $uids ) {
			return array();
		}
		$res = $this->command( 'UID FETCH ' . implode( ',', array_map( 'intval', $uids ) ) . ' (UID FLAGS INTERNALDATE RFC822.SIZE BODY.PEEK[HEADER.FIELDS (FROM TO CC SUBJECT DATE CONTENT-TYPE MESSAGE-ID)])' );
		$out = array();
		foreach ( $res['untagged'] as $u ) {
			$f = $this->fetch_items( $u );
			if ( ! $f || empty( $f['UID'] ) ) {
				continue;
			}
			$header = '';
			foreach ( $f as $k => $v ) {
				if ( 0 === strpos( $k, 'BODY[HEADER' ) ) {
					$header = (string) $v;
				}
			}
			$h     = Riict_Mime::parse_headers( $header );
			$flags = array_map( 'strtolower', is_array( $f['FLAGS'] ?? null ) ? $f['FLAGS'] : array() );
			$uid   = (int) $f['UID'];
			$date  = isset( $h['date'] ) ? strtotime( $h['date'] ) : false;
			if ( ! $date && isset( $f['INTERNALDATE'] ) ) {
				$date = strtotime( (string) $f['INTERNALDATE'] );
			}
			$out[ $uid ] = array(
				'uid'     => $uid,
				'from'    => Riict_Mime::parse_addresses( $h['from'] ?? '' ),
				'to'      => Riict_Mime::parse_addresses( $h['to'] ?? '' ),
				'subject' => $h['subject'] ?? '',
				'date'    => $date ? $date : 0,
				'size'    => (int) ( $f['RFC822.SIZE'] ?? 0 ),
				'seen'    => in_array( '\\seen', $flags, true ),
				'flagged' => in_array( '\\flagged', $flags, true ),
				'answered' => in_array( '\\answered', $flags, true ),
				'attach'  => (bool) preg_match( '#multipart/mixed#i', $h['content-type'] ?? '' ),
				'message_id' => trim( (string) ( $h['message-id'] ?? '' ) ),
			);
		}
		return $out;
	}

	/**
	 * Complete source of a message.
	 *
	 * @param int  $uid  UID.
	 * @param bool $peek Do not mark as read.
	 * @return string '' if not found.
	 */
	public function source( $uid, $peek = true ) {
		$res = $this->command( 'UID FETCH ' . (int) $uid . ' (UID ' . ( $peek ? 'BODY.PEEK[]' : 'BODY[]' ) . ')' );
		foreach ( $res['untagged'] as $u ) {
			$f = $this->fetch_items( $u );
			if ( $f && (int) ( $f['UID'] ?? 0 ) === (int) $uid && isset( $f['BODY[]'] ) ) {
				return (string) $f['BODY[]'];
			}
		}
		return '';
	}

	/**
	 * Sets or removes flags.
	 *
	 * @param int[]  $uids  UIDs.
	 * @param string $flag  e.g. \Seen.
	 * @param bool   $on    Set or remove.
	 */
	public function flag( $uids, $flag, $on = true ) {
		if ( ! $uids ) {
			return;
		}
		$this->command( 'UID STORE ' . implode( ',', array_map( 'intval', $uids ) ) . ( $on ? ' +FLAGS.SILENT (' : ' -FLAGS.SILENT (' ) . $flag . ')' );
	}

	/**
	 * Moves messages to another folder.
	 *
	 * @param int[]  $uids   UIDs.
	 * @param string $folder Target (UTF-8).
	 */
	public function move( $uids, $folder ) {
		if ( ! $uids ) {
			return;
		}
		$set    = implode( ',', array_map( 'intval', $uids ) );
		$target = $this->quote( self::encode_folder( $folder ) );
		if ( $this->has( 'MOVE' ) ) {
			$this->command( 'UID MOVE ' . $set . ' ' . $target );
			return;
		}
		$this->command( 'UID COPY ' . $set . ' ' . $target );
		$this->delete( $uids );
	}

	/**
	 * Deletes messages permanently.
	 *
	 * @param int[] $uids UIDs.
	 */
	public function delete( $uids ) {
		if ( ! $uids ) {
			return;
		}
		$this->flag( $uids, '\\Deleted', true );
		if ( $this->has( 'UIDPLUS' ) ) {
			$this->command( 'UID EXPUNGE ' . implode( ',', array_map( 'intval', $uids ) ) );
		} else {
			$this->command( 'EXPUNGE' );
		}
	}

	/**
	 * Stores a message in a folder (e.g. the sent message).
	 *
	 * @param string $folder  UTF-8 name.
	 * @param string $message Complete message (CRLF).
	 * @param string $flags   e.g. \Seen.
	 */
	public function append( $folder, $message, $flags = '\\Seen' ) {
		$message = preg_replace( "/\r?\n/", "\r\n", (string) $message );
		$tag     = $this->next_tag();
		$this->write( $tag . ' APPEND ' . $this->quote( self::encode_folder( $folder ) ) . ' (' . $flags . ') {' . strlen( $message ) . "}\r\n" );
		$line = $this->read_line();
		if ( 0 !== strpos( $line, '+' ) ) {
			throw new Riict_Imap_Exception( esc_html( __( 'The server refused to store the message.', 'riict-intranet' ) ) );
		}
		$this->write( $message . "\r\n" );
		$this->read_response( $tag );
	}

	/* ---------- protocol ---------- */

	/**
	 * Next command tag.
	 *
	 * @return string
	 */
	private function next_tag() {
		++$this->tag;
		return 'R' . $this->tag;
	}

	/**
	 * Writes to the socket.
	 *
	 * @param string $data Data.
	 * @throws Riict_Imap_Exception When not connected.
	 */
	private function write( $data ) {
		if ( ! $this->sock ) {
			throw new Riict_Imap_Exception( esc_html( __( 'Not connected to the mail server.', 'riict-intranet' ) ) );
		}
		$len  = strlen( $data );
		$done = 0;
		while ( $done < $len ) {
			$n = fwrite( $this->sock, substr( $data, $done, 65536 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- network socket, not a file.
			if ( false === $n || 0 === $n ) {
				throw new Riict_Imap_Exception( esc_html( __( 'The connection to the mail server was interrupted.', 'riict-intranet' ) ) );
			}
			$done += $n;
		}
	}

	/**
	 * Reads one line (without CRLF).
	 *
	 * @return string
	 * @throws Riict_Imap_Exception On timeout.
	 */
	private function read_line() {
		$line = fgets( $this->sock );
		if ( false === $line ) {
			throw new Riict_Imap_Exception( esc_html( __( 'The mail server did not answer in time.', 'riict-intranet' ) ) );
		}
		return rtrim( $line, "\r\n" );
	}

	/**
	 * Reads exactly $n bytes.
	 *
	 * @param int $n Bytes.
	 * @return string
	 * @throws Riict_Imap_Exception On timeout.
	 */
	private function read_bytes( $n ) {
		$buf = '';
		while ( strlen( $buf ) < $n ) {
			$chunk = fread( $this->sock, min( 65536, $n - strlen( $buf ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- network socket, not a file.
			if ( false === $chunk || '' === $chunk ) {
				$meta = stream_get_meta_data( $this->sock );
				if ( ! empty( $meta['timed_out'] ) || feof( $this->sock ) ) {
					throw new Riict_Imap_Exception( esc_html( __( 'The mail server did not answer in time.', 'riict-intranet' ) ) );
				}
				continue;
			}
			$buf .= $chunk;
		}
		return $buf;
	}

	/**
	 * Sends a command and reads the response.
	 *
	 * @param string $cmd Command without tag.
	 * @return array untagged (parsed lists), status line.
	 */
	public function command( $cmd ) {
		$tag = $this->next_tag();
		// Literals ({n}CRLF data): wait for the server's "+" before sending the data.
		$parts = preg_split( '/(\{\d+\}\r\n)/', $tag . ' ' . $cmd, -1, PREG_SPLIT_DELIM_CAPTURE );
		$count = count( $parts );
		for ( $i = 0; $i < $count; $i++ ) {
			$chunk = $parts[ $i ];
			if ( $i + 1 < $count && preg_match( '/^\{\d+\}\r\n$/', $parts[ $i + 1 ] ) ) {
				$this->write( $chunk . $parts[ $i + 1 ] );
				$line = $this->read_line();
				if ( 0 !== strpos( $line, '+' ) ) {
					throw new Riict_Imap_Exception( esc_html( trim( preg_replace( '/^\S+\s/', '', $line ) ) ) );
				}
				++$i;
				continue;
			}
			$this->write( $chunk );
		}
		$this->write( "\r\n" );
		return $this->read_response( $tag );
	}

	/**
	 * Reads the response to a tagged command.
	 *
	 * @param string $tag Tag.
	 * @return array
	 * @throws Riict_Imap_Exception On NO/BAD.
	 */
	private function read_response( $tag ) {
		$untagged = array();
		for ( ;; ) {
			$line = $this->read_full();
			if ( 0 === strpos( $line['text'], $tag . ' ' ) ) {
				$status = strtoupper( substr( $line['text'], strlen( $tag ) + 1, 2 ) );
				if ( 'OK' !== $status ) {
					throw new Riict_Imap_Exception( esc_html( trim( substr( $line['text'], strlen( $tag ) + 1 ) ) ) );
				}
				return array( 'untagged' => $untagged, 'status' => $line['text'] );
			}
			if ( 0 === strpos( $line['text'], '* ' ) ) {
				$untagged[] = $this->parse( substr( $line['text'], 2 ), $line['literals'] );
			}
			// "+" continuation lines and anything else are ignored here.
		}
	}

	/**
	 * Reads a logical response line including literals.
	 *
	 * Literals are replaced by placeholders "\0L<n>\0".
	 *
	 * @return array text, literals
	 */
	private function read_full() {
		$text     = '';
		$literals = array();
		for ( ;; ) {
			$line = $this->read_line();
			if ( preg_match( '/\{(\d+)\+?\}$/', $line, $m ) ) {
				$text      .= substr( $line, 0, -strlen( $m[0] ) ) . "\0L" . count( $literals ) . "\0";
				$literals[] = $this->read_bytes( (int) $m[1] );
				continue;
			}
			$text .= $line;
			return array( 'text' => $text, 'literals' => $literals );
		}
	}

	/**
	 * Parses a response into nested arrays of strings (NIL = null).
	 *
	 * @param string $s        Text.
	 * @param array  $literals Literals.
	 * @return array
	 */
	private function parse( $s, $literals ) {
		$pos   = 0;
		$len   = strlen( $s );
		$stack = array( array() );
		while ( $pos < $len ) {
			$c = $s[ $pos ];
			if ( ' ' === $c ) {
				++$pos;
				continue;
			}
			if ( '(' === $c ) {
				$stack[] = array();
				++$pos;
				continue;
			}
			if ( ')' === $c ) {
				$list = array_pop( $stack );
				if ( ! $stack ) {
					$stack[] = array();
				}
				$stack[ count( $stack ) - 1 ][] = $list;
				++$pos;
				continue;
			}
			if ( '"' === $c ) {
				$out = '';
				++$pos;
				while ( $pos < $len && '"' !== $s[ $pos ] ) {
					if ( '\\' === $s[ $pos ] && $pos + 1 < $len ) {
						++$pos;
					}
					$out .= $s[ $pos ];
					++$pos;
				}
				++$pos;
				$stack[ count( $stack ) - 1 ][] = $out;
				continue;
			}
			if ( "\0" === $c && 'L' === ( $s[ $pos + 1 ] ?? '' ) ) {
				$end = strpos( $s, "\0", $pos + 1 );
				$idx = (int) substr( $s, $pos + 2, $end - $pos - 2 );
				$stack[ count( $stack ) - 1 ][] = $literals[ $idx ] ?? '';
				$pos = $end + 1;
				continue;
			}
			// atom (may contain [..] sections, e.g. BODY[HEADER.FIELDS (FROM)])
			$start = $pos;
			$depth = 0;
			while ( $pos < $len ) {
				$ch = $s[ $pos ];
				if ( '[' === $ch ) {
					++$depth;
				} elseif ( ']' === $ch ) {
					--$depth;
				} elseif ( 0 === $depth && ( ' ' === $ch || '(' === $ch || ')' === $ch ) ) {
					break;
				}
				++$pos;
			}
			$atom = substr( $s, $start, $pos - $start );
			$stack[ count( $stack ) - 1 ][] = ( 'NIL' === strtoupper( $atom ) ) ? null : $atom;
		}
		while ( count( $stack ) > 1 ) {
			$list = array_pop( $stack );
			$stack[ count( $stack ) - 1 ][] = $list;
		}
		return $stack[0];
	}

	/**
	 * Items of an untagged FETCH response as key => value.
	 *
	 * @param array $u Parsed untagged response ("12", "FETCH", (...)).
	 * @return array|null
	 */
	private function fetch_items( $u ) {
		if ( ! isset( $u[1], $u[2] ) || 'FETCH' !== strtoupper( (string) $u[1] ) || ! is_array( $u[2] ) ) {
			return null;
		}
		$out = array();
		$l   = $u[2];
		for ( $i = 0; $i + 1 < count( $l ); $i += 2 ) {
			$key = strtoupper( (string) $l[ $i ] );
			// BODY[] may come back as BODY[]<0> etc.
			$key         = preg_replace( '/<\d+>$/', '', $key );
			$out[ $key ] = $l[ $i + 1 ];
		}
		return $out;
	}

	/**
	 * Quotes a string for IMAP.
	 *
	 * @param string $s String.
	 * @return string
	 */
	private function quote( $s ) {
		$s = (string) $s;
		if ( preg_match( '/[\r\n\x00]/', $s ) || preg_match( '/[^\x20-\x7e]/', $s ) ) {
			// non-ASCII (e.g. a password with umlauts) as a literal
			return '{' . strlen( $s ) . "}\r\n" . $s;
		}
		return '"' . str_replace( array( '\\', '"' ), array( '\\\\', '\\"' ), $s ) . '"';
	}

	/**
	 * Folder name UTF-8 -> modified UTF-7.
	 *
	 * @param string $name UTF-8.
	 * @return string
	 */
	public static function encode_folder( $name ) {
		return mb_convert_encoding( (string) $name, 'UTF7-IMAP', 'UTF-8' );
	}

	/**
	 * Folder name modified UTF-7 -> UTF-8.
	 *
	 * @param string $raw Raw name.
	 * @return string
	 */
	public static function decode_folder( $raw ) {
		return mb_convert_encoding( (string) $raw, 'UTF-8', 'UTF7-IMAP' );
	}
}

/* ==================================================================
 * MIME parser
 * ================================================================== */

/**
 * Parses e-mail messages.
 */
class Riict_Mime {

	/**
	 * Splits a message into headers and body.
	 *
	 * @param string $raw Message.
	 * @return array header (raw), body
	 */
	public static function split( $raw ) {
		$raw = (string) $raw;
		$pos = strpos( $raw, "\r\n\r\n" );
		$sep = 4;
		$alt = strpos( $raw, "\n\n" );
		if ( false === $pos || ( false !== $alt && $alt < $pos ) ) {
			$pos = $alt;
			$sep = 2;
		}
		if ( false === $pos ) {
			return array( $raw, '' );
		}
		return array( substr( $raw, 0, $pos ), substr( $raw, $pos + $sep ) );
	}

	/**
	 * Headers as lower-case name => decoded UTF-8 value (first occurrence).
	 *
	 * @param string $header Raw header block.
	 * @return array
	 */
	public static function parse_headers( $header ) {
		$header = preg_replace( "/\r?\n[ \t]+/", ' ', (string) $header );
		$out    = array();
		foreach ( preg_split( "/\r?\n/", $header ) as $line ) {
			$p = strpos( $line, ':' );
			if ( false === $p ) {
				continue;
			}
			$name = strtolower( trim( substr( $line, 0, $p ) ) );
			if ( isset( $out[ $name ] ) ) {
				continue;
			}
			$out[ $name ] = self::decode_header( trim( substr( $line, $p + 1 ) ) );
		}
		return $out;
	}

	/**
	 * Decodes encoded words (=?utf-8?B?...?=) and 8-bit headers to UTF-8.
	 *
	 * @param string $value Header value.
	 * @return string
	 */
	public static function decode_header( $value ) {
		$value = (string) $value;
		if ( false !== strpos( $value, '=?' ) ) {
			// adjacent encoded words are joined without the space between them
			$value = preg_replace( '/(\?=)\s+(=\?)/', '$1$2', $value );
			$value = preg_replace_callback(
				'/=\?([^?]+)\?([bBqQ])\?([^?]*)\?=/',
				function ( $m ) {
					$charset = preg_replace( '/\*.*$/', '', $m[1] );
					$data    = 'B' === strtoupper( $m[2] ) ? base64_decode( $m[3] ) : quoted_printable_decode( str_replace( '_', ' ', $m[3] ) );
					return Riict_Mime::to_utf8( (string) $data, $charset );
				},
				$value
			);
			return $value;
		}
		if ( ! mb_check_encoding( $value, 'UTF-8' ) ) {
			$value = self::to_utf8( $value, 'Windows-1252' );
		}
		return $value;
	}

	/**
	 * Converts a string to UTF-8.
	 *
	 * @param string $s       String.
	 * @param string $charset Charset of the string.
	 * @return string
	 */
	public static function to_utf8( $s, $charset ) {
		$charset = strtoupper( trim( (string) $charset, " \"'" ) );
		if ( '' === $charset || 'UTF-8' === $charset || 'UTF8' === $charset || 'US-ASCII' === $charset ) {
			return mb_check_encoding( $s, 'UTF-8' ) ? $s : mb_convert_encoding( $s, 'UTF-8', 'Windows-1252' );
		}
		if ( 'ISO-8859-1' === $charset || 'LATIN1' === $charset ) {
			$charset = 'Windows-1252'; // superset, as mail clients do
		}
		$out = false;
		if ( in_array( $charset, array_map( 'strtoupper', mb_list_encodings() ), true ) ) {
			$out = mb_convert_encoding( $s, 'UTF-8', $charset );
		} elseif ( function_exists( 'iconv' ) ) {
			$out = @iconv( $charset, 'UTF-8//IGNORE', $s ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- unknown charsets fall back below.
		}
		return ( false === $out || null === $out ) ? mb_convert_encoding( $s, 'UTF-8', 'Windows-1252' ) : $out;
	}

	/**
	 * Parameters of a header value (e.g. charset, boundary, filename incl. RFC 2231).
	 *
	 * @param string $value Header value.
	 * @return array main (lower case) + params
	 */
	public static function header_params( $value ) {
		$parts  = preg_split( '/;(?=(?:[^"]*"[^"]*")*[^"]*$)/', (string) $value );
		$main   = strtolower( trim( array_shift( $parts ) ) );
		$params = array();
		$multi  = array();
		foreach ( $parts as $p ) {
			$eq = strpos( $p, '=' );
			if ( false === $eq ) {
				continue;
			}
			$k = strtolower( trim( substr( $p, 0, $eq ) ) );
			$v = trim( substr( $p, $eq + 1 ) );
			if ( strlen( $v ) > 1 && '"' === $v[0] ) {
				$v = stripcslashes( substr( $v, 1, -1 ) );
			}
			if ( preg_match( '/^([a-z0-9-]+)\*(\d+)?(\*)?$/', $k, $m ) ) {
				// RFC 2231: filename*=utf-8''name or filename*0*=...
				$multi[ $m[1] ][ (int) ( $m[2] ?? 0 ) ] = array( $v, ! empty( $m[3] ) || ( '' === ( $m[2] ?? '' ) ) );
				continue;
			}
			$params[ $k ] = self::decode_header( $v );
		}
		foreach ( $multi as $k => $chunks ) {
			ksort( $chunks );
			$charset = 'UTF-8';
			$val     = '';
			foreach ( $chunks as $i => $c ) {
				list( $v, $encoded ) = $c;
				if ( 0 === $i && $encoded && preg_match( "/^([^']*)'[^']*'(.*)$/", $v, $mm ) ) {
					$charset = $mm[1] ? $mm[1] : 'UTF-8';
					$v       = $mm[2];
				}
				$val .= $encoded ? rawurldecode( $v ) : $v;
			}
			$params[ $k ] = self::to_utf8( $val, $charset );
		}
		return array( 'main' => $main, 'params' => $params );
	}

	/**
	 * Parses an address list into name/email pairs.
	 *
	 * @param string $value Decoded header value.
	 * @return array[]
	 */
	public static function parse_addresses( $value ) {
		$out = array();
		foreach ( preg_split( '/,(?=(?:[^"]*"[^"]*")*[^"]*$)/', (string) $value ) as $part ) {
			$part = trim( $part );
			if ( '' === $part ) {
				continue;
			}
			if ( preg_match( '/^(.*)<([^>]+)>\s*$/', $part, $m ) ) {
				$name  = trim( trim( $m[1] ), '"' );
				$email = trim( $m[2] );
			} else {
				$name  = '';
				$email = trim( $part, '<> ' );
			}
			$out[] = array( 'name' => $name, 'email' => $email );
		}
		return $out;
	}

	/**
	 * Decodes a body according to its transfer encoding.
	 *
	 * @param string $body     Body.
	 * @param string $encoding Content-Transfer-Encoding.
	 * @return string
	 */
	public static function decode_body( $body, $encoding ) {
		$encoding = strtolower( trim( (string) $encoding ) );
		if ( 'base64' === $encoding ) {
			return (string) base64_decode( preg_replace( '/[^A-Za-z0-9+\/=]/', '', $body ) );
		}
		if ( 'quoted-printable' === $encoding ) {
			return quoted_printable_decode( $body );
		}
		return $body;
	}

	/**
	 * Parses a message: headers, text, html, attachments.
	 *
	 * Attachments get a part id ("1.2"); their content is only returned for
	 * the part asked for ($want), to keep memory low.
	 *
	 * @param string $raw  Message source.
	 * @param string $want Part id whose content is wanted ('' = none, '*' = all).
	 * @return array
	 */
	public static function parse( $raw, $want = '' ) {
		list( $hraw, $body ) = self::split( $raw );
		$headers             = self::parse_headers( $hraw );
		$result              = array(
			'headers'     => $headers,
			'text'        => '',
			'html'        => '',
			'attachments' => array(),
			'inline'      => array(),
		);
		self::walk( $headers, $body, '1', $want, $result );
		return $result;
	}

	/**
	 * Walks the MIME tree.
	 *
	 * @param array  $headers Headers of the part.
	 * @param string $body    Body of the part.
	 * @param string $id      Part id.
	 * @param string $want    Wanted attachment content.
	 * @param array  $result  Result (by reference).
	 * @param int    $depth   Recursion depth.
	 */
	private static function walk( $headers, $body, $id, $want, &$result, $depth = 0 ) {
		if ( $depth > 20 ) {
			return;
		}
		$ct    = self::header_params( $headers['content-type'] ?? 'text/plain; charset=us-ascii' );
		$type  = $ct['main'] ? $ct['main'] : 'text/plain';
		$disp  = self::header_params( $headers['content-disposition'] ?? '' );
		$fname = $disp['params']['filename'] ?? ( $ct['params']['name'] ?? '' );

		if ( 0 === strpos( $type, 'multipart/' ) && ! empty( $ct['params']['boundary'] ) ) {
			$b     = '--' . $ct['params']['boundary'];
			$parts = explode( $b, $body );
			array_shift( $parts ); // preamble
			$n = 0;
			foreach ( $parts as $part ) {
				if ( 0 === strpos( $part, '--' ) ) {
					break; // closing boundary
				}
				$part = preg_replace( '/^\r?\n/', '', $part );
				$part = preg_replace( '/\r?\n$/', '', $part );
				list( $ph, $pb ) = self::split( $part );
				++$n;
				self::walk( self::parse_headers( $ph ), $pb, $id . '.' . $n, $want, $result, $depth + 1 );
			}
			return;
		}

		if ( 'message/rfc822' === $type && 'attachment' !== $disp['main'] ) {
			$fname = $fname ? $fname : ( ( self::parse_headers( self::split( $body )[0] )['subject'] ?? 'message' ) . '.eml' );
		}

		$is_attachment = 'attachment' === $disp['main'] || ( '' !== $fname && ! in_array( $type, array( 'text/plain', 'text/html' ), true ) ) || 'message/rfc822' === $type;
		$cid           = isset( $headers['content-id'] ) ? trim( $headers['content-id'], '<> ' ) : '';

		if ( ! $is_attachment && ( 'text/plain' === $type || 'text/html' === $type ) && '' === $fname ) {
			$text = self::to_utf8( self::decode_body( $body, $headers['content-transfer-encoding'] ?? '' ), $ct['params']['charset'] ?? '' );
			if ( 'text/html' === $type ) {
				$result['html'] .= $text;
			} else {
				$result['text'] .= ( '' !== $result['text'] ? "\n\n" : '' ) . $text;
			}
			return;
		}

		$item = array(
			'part' => $id,
			'name' => '' !== $fname ? $fname : ( $cid ? $cid : 'part-' . $id ),
			'type' => $type,
			'cid'  => $cid,
		);
		$content      = null;
		$need_content = '*' === $want || $want === $id;
		$decoded      = self::decode_body( $body, $headers['content-transfer-encoding'] ?? '' );
		$item['size'] = strlen( $decoded );
		if ( $need_content ) {
			$item['content'] = $decoded;
		}
		if ( $cid && 0 === strpos( $type, 'image/' ) && 'attachment' !== $disp['main'] ) {
			$result['inline'][] = $item;
		} else {
			$result['attachments'][] = $item;
		}
	}
}

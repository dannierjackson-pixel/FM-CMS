<?php
/*
 +=====================================================================+
 |    _   _ _        _       _____ _                        _ _        |
 |   | \ | (_)_ __  (_) __ _|  ___(_)_ __ _____      ____ _| | |       |
 |   |  \| | | '_ \ | |/ _` | |_  | | '__/ _ \ \ /\ / / _` | | |       |
 |   | |\  | | | | || | (_| |  _| | | | |  __/\ V  V / (_| | | |       |
 |   |_| \_|_|_| |_|/ |\__,_|_|   |_|_|  \___| \_/\_/ \__,_|_|_|       |
 |                |__/                                                 |
 |  (c) NinTechNet Limited ~ https://nintechnet.com/                   |
 +=====================================================================+
*/

if ( class_exists('NinjaFirewallPro_mail') ) {
	return;
}

class NinjaFirewallPro_mail {
	/**
	 * Send an email using the PHP mail() function.
	 */
	public static function PHPsend(
		$recipients,
		$subject,
		$message,
		$attachment			= '',
		$attachment_name	= ''
	) {

		if (! function_exists('mail') ) {
			/**
			 * There's nothing we can do here.
			 */
			return false;
		}
		/**
		 * Loop though multiple recipients.
		 */
		$users = explode(',', $recipients );
		foreach( $users as $user ) {
			$to = trim( $user );

			if ( empty( $to ) ) {
				continue;
			}

			$headers			= '';
			$return_path	= "postmaster@{$_SERVER['SERVER_NAME']}";
			/**
			 * Multipart mime for attachments.
			 */
			if (! empty( $attachment ) ) {
				$random_hash = md5( date('r', time() ) );
				$headers .= "MIME-Version: 1.0\r\n";
				$headers .= "Content-Type: multipart/mixed; boundary=\"NFWP-mixed-{$random_hash}\"\r\n";
				$headers .= 'From: "NinjaFirewall" <'. $return_path .">\r\n";
				$body = '--NFWP-mixed-' . $random_hash . "\n" .
				'Content-Type: multipart/alternative; boundary="NFWP-alt-' . $random_hash . '"' . "\n\n" .
				'--NFWP-alt-' . $random_hash . "\n" .
				'Content-Type: text/plain; charset="UTF-8"'. "\n" .
				'Content-Transfer-Encoding: 7bit'. "\n\n" .
				$message ."\n".
				'--NFWP-alt-' . $random_hash . '--'. "\n\n\n" .
				'--NFWP-mixed-' . $random_hash . "\n" .
				'Content-Type: text/plain; name="'. $attachment_name .'"'. "\n" .
				'Content-Transfer-Encoding: base64' . "\n" .
				'Content-Disposition: attachment' . "\n\n" .
				chunk_split( base64_encode( $attachment ) ) . "\n" .
				'--NFWP-mixed-' . $random_hash . '--' . "\n\n";

				mail( $to, $subject, $body, $headers, "-f{$return_path}" );
			/**
			 * No attachment.
			 */
			} else {
				$headers .= "Content-Transfer-Encoding: 7bit\r\n";
				$headers .= "Content-Type: text/plain; charset=\"UTF-8\"\r\n";
				$headers .= "MIME-Version: 1.0\r\n";

				mail( $to, $subject, $message, $headers, "-f{$return_path}" );
			}
		}
	}

}

// =====================================================================
// EOF

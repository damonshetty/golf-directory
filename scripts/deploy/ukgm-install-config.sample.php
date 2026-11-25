<?php
/**
 * Copy to ukgm-install-config.php, fill in, upload next to ukgm-install.php. The installer's "config" step writes
 * wp-config.php from it and then DELETES this file. Never commit the filled copy, never paste it into chat.
 * Values come from IONOS: Hosting > Databases (MySQL) > the new database's details.
 */
return array(
	'db_host'     => 'dbXXXXXXXXXX.hosting-data.io', // IONOS "Host name" (add :3306 only if IONOS shows a port)
	'db_name'     => 'dbsXXXXXXXX',                  // IONOS "Database name"
	'db_user'     => 'dbuXXXXXXXX',                  // IONOS "User name"
	'db_password' => '',                             // the password set when the database was created
	'host'        => 'ukgolfmap.co.uk',              // final host, no https:// (or the IONOS test domain for now)
	'admin_email' => '',                             // TBC by Damon (e.g. hello@ukgolfmap.co.uk once forwarding works)
);

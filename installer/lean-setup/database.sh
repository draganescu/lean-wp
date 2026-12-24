#!/bin/sh
# Installs a local MariaDB server if there is no MySQL or MariaDB yet, makes a database for this site and tells
# setup about it. Nobody has to copy a password.
# Usage: sudo sh lean-setup/database.sh
#
# It works with apt, dnf and apk. A server that already runs stays as it is and gets one more database and user.
set -eu

here=$(cd "$(dirname "$0")" && pwd)
stop() {
	echo "$1" >&2
	exit 1
}
[ "$(id -u)" = 0 ] || stop "Run this as root: sudo sh $here/database.sh"
[ ! -e "$here/database.php" ] || stop "Setup already has a database from this script. To make another one, delete $here/database.php first."

client() {
	if command -v mariadb > /dev/null; then mariadb "$@"; else mysql "$@"; fi
}
answers() {
	{ command -v mariadb || command -v mysql; } > /dev/null && client -e 'SELECT 1' > /dev/null 2>&1
}

if ! command -v mariadbd > /dev/null && ! command -v mysqld > /dev/null && ! answers; then
	echo "Installing MariaDB"
	if command -v apt-get > /dev/null; then
		apt-get update -qq
		DEBIAN_FRONTEND=noninteractive apt-get install -y -qq mariadb-server > /dev/null
	elif command -v dnf > /dev/null; then
		dnf install -y -q mariadb-server
	elif command -v apk > /dev/null; then
		apk add --quiet --no-cache mariadb mariadb-client
	else
		stop "This script knows apt, dnf and apk. Install MySQL or MariaDB another way, then enter its details in setup."
	fi
fi

if ! answers; then
	echo "Starting the database server"
	if [ -d /run/systemd/system ]; then
		systemctl enable --quiet --now mariadb 2> /dev/null || systemctl enable --quiet --now mysql
	elif [ -d /run/openrc ]; then
		if [ ! -d /var/lib/mysql/mysql ]; then rc-service mariadb setup; fi
		rc-service mariadb start
		rc-update add mariadb
	else
		# In a container, nothing starts services.
		echo "Nothing here starts services, so make sure that the database server starts together with the container."
		mkdir -p /run/mysqld
		chown mysql:mysql /run/mysqld
		if [ ! -d /var/lib/mysql/mysql ]; then mariadb-install-db --user=mysql --datadir=/var/lib/mysql > /dev/null; fi
		if command -v mariadbd-safe > /dev/null; then safe=mariadbd-safe; else safe=mysqld_safe; fi
		nohup "$safe" --user=mysql > /dev/null 2>&1 &
	fi
	tries=0
	until answers; do
		tries=$((tries + 1))
		[ "$tries" -lt 30 ] || stop "The database server does not let root in without a password. Make a database yourself and enter its details in setup."
		sleep 1
	done
fi

random() {
	od -An -N"$1" -tx1 /dev/urandom | tr -d ' \n'
}
name=wordpress_$(random 4)
password=$(random 24)
# The password goes through standard input, so that it is not in the list of processes.
client << SQL
CREATE DATABASE $name CHARACTER SET utf8mb4;
CREATE USER '$name'@'localhost' IDENTIFIED BY '$password';
GRANT ALL PRIVILEGES ON $name.* TO '$name'@'localhost';
SQL
# PHP may expect the socket in another place.
socket=$(client -N -B -e 'SELECT @@socket')

umask 077
cat > "$here/database.php" << PHP
<?php
return array( 'host' => 'localhost:$socket', 'name' => '$name', 'user' => '$name', 'password' => '$password' );
PHP
# The web server can write to this folder, so its owner or group is the web server.
chown "$(stat -c %u:%g "$here")" "$here/database.php"
chmod 640 "$here/database.php"

echo "The database $name is ready, and setup uses it."
if command -v php > /dev/null && ! php -m | grep -qx mysqli; then
	echo "PHP has no MySQL support yet. Install the package for it (php-mysql, php-mysqlnd or php-mysqli) and restart the web server."
fi

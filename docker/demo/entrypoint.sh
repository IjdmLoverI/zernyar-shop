#!/bin/sh
# Starts WordPress with the stock entrypoint, then installs and fills the store once.
# The marker file tells the health check, and the next start, that the store is ready.
set -eu

docker-entrypoint.sh "$@" &
server=$!
trap 'kill -TERM "$server" 2>/dev/null; wait "$server"; exit 0' TERM INT

ready=/var/www/html/.zernyar-ready
if [ ! -f "$ready" ]; then
	(
		# wp-config.php is written by the stock entrypoint.
		while [ ! -f /var/www/html/wp-config.php ]; do sleep 1; done
		cd /var/www/html
		export SITE_URL="${WP_SITE_URL:?WP_SITE_URL is not set}"
		# Runs as www-data so the files it creates belong to the web server.
		if runuser -u www-data -- env HOME=/tmp sh /usr/local/share/zernyar/provision.sh \
			&& runuser -u www-data -- touch "$ready"; then
			echo "Zernyar demo is ready: $SITE_URL"
		else
			echo "Zernyar demo setup failed; see the messages above." >&2
			kill -TERM "$server" 2>/dev/null
		fi
	) &
fi

wait "$server"

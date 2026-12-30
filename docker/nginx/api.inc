# Every backend request goes through Laravel's front controller; nginx never
# looks for PHP files itself, so it does not need the backend sources.
location ~ ^/(api/|up$) {
    # Resolved per request: a recreated "app" container may get a new address.
    resolver 127.0.0.11 valid=10s;
    set $php_upstream app:9000;

    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME /var/www/public/index.php;
    fastcgi_param SCRIPT_NAME /index.php;
    fastcgi_hide_header X-Powered-By;
    fastcgi_read_timeout 60s;
    fastcgi_pass $php_upstream;
}

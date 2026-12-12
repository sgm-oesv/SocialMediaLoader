<?php
// Router für den lokalen Fixture-Server (php -S 127.0.0.1:PORT tests/fixtures/router.php)
$p = (string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$dir = __DIR__;
if (str_contains($p, 'youtube'))            { $f = 'youtube.xml'; $ct = 'application/rss+xml'; }
elseif (str_contains($p, 'vimeo'))          { $f = 'vimeo.xml'; $ct = 'application/rss+xml'; }
elseif (str_contains($p, 'by/username'))    { $f = 'twitter_user.json'; $ct = 'application/json'; }
elseif (str_contains($p, '/tweets'))        { $f = 'twitter_tweets.json'; $ct = 'application/json'; }
elseif (str_contains($p, '/fberr/'))        { http_response_code(400); header('Content-Type: application/json'); exit('{"error":{"message":"API access deactivated. To reactivate, go to the My Apps page to unarchive it.","type":"OAuthException","code":200,"error_subcode":5258004}}'); }
elseif (str_contains($p, '/fbperm/'))       { http_response_code(400); header('Content-Type: application/json'); exit('{"error":{"message":"(#100) Object does not exist, cannot be loaded due to missing permission or reviewable feature. This endpoint requires the \'pages_read_engagement\' permission or the \'Page Public Content Access\' feature.","type":"OAuthException","code":100}}'); }
elseif (str_contains($p, '/fb/'))           { $f = 'fb.json'; $ct = 'application/json'; }
elseif (str_contains($p, '/ig/'))           { $f = 'ig.json'; $ct = 'application/json'; }
elseif (str_contains($p, '/li403/ugcPosts') || str_contains($p, '/lishares/ugcPosts')) { http_response_code(403); header('Content-Type: application/json'); exit('{"status":403,"serviceErrorCode":100,"code":"ACCESS_DENIED","message":"Not enough permissions to access: ugcPosts.FINDER-authors.NO_VERSION"}'); }
elseif (str_contains($p, '/li403/organizations') || str_contains($p, '/liorg403/organizations')) { http_response_code(403); header('Content-Type: application/json'); exit('{"status":403,"serviceErrorCode":100,"code":"ACCESS_DENIED","message":"Not enough permissions to access: organizations.GET.NO_VERSION"}'); }
elseif (str_contains($p, '/lishares/shares')) { $f = 'li_shares.json'; $ct = 'application/json'; }
elseif (str_contains($p, 'ugcPosts'))       { $f = 'li.json'; $ct = 'application/json'; }
elseif (str_contains($p, 'organizations'))  { $f = 'li_org.json'; $ct = 'application/json'; }
else { http_response_code(404); exit('no fixture for ' . $p); }
header('Content-Type: ' . $ct);
readfile($dir . '/' . $f);

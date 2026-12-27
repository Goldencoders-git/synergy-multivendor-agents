<?php
$_SERVER['HTTP_HOST'] = 'projects.test';
$_SERVER['SERVER_NAME'] = 'projects.test';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['SCRIPT_NAME'] = '/index.php';
define('WP_USE_THEMES', false);
require_once 'D:/wamp64/www/wordpressProjects/wp-load.php';

$principalId = 1;
$userId = 181;
$bulk = \SMA\Core\Notifications\Durable\NotificationRuntime::bulk(
	\SMA\Core\Notifications\Durable\NotificationRuntime::service(null, new \SMA\Core\Principal\WpPrincipalRepository()),
	new \SMA\Core\Principal\WpPrincipalRepository()
);
$service = \SMA\Core\Notifications\Durable\NotificationRuntime::service(null, new \SMA\Core\Principal\WpPrincipalRepository());
$config = [
	'categories' => $service->store()->categories(),
	'importance' => $service->store()->importanceLevels(),
	'impact'     => $service->store()->impactLevels(),
];
$category = (string) ( $config['categories'][0]['category_key'] ?? '' );
$importance = (string) ( $config['importance'][0]['level_key'] ?? '' );
$impact = (string) ( $config['impact'][0]['level_key'] ?? '' );

$payload = [
	'category_key'   => $category,
	'importance_key' => $importance,
	'impact_key'     => $impact,
	'title_en'       => 'E2E bulk preview',
	'message_en'     => 'Previewed against the live engine.',
	'title_fa'       => '',
	'message_fa'     => '',
	'target_type'    => 'users',
	'user_ids'       => [ 181 ],
];

$result = $bulk->preview( $userId, $principalId, $payload );
echo "defaults: category={$category} importance={$importance} impact={$impact}\n";
echo "preview(defaults): ", json_encode( $result, JSON_UNESCAPED_UNICODE ), "\n";

foreach ( $config['categories'] as $row ) {
	$payload['category_key'] = (string) $row['category_key'];
	$payload['importance_key'] = (string) ( $config['importance'][0]['level_key'] ?? '' );
	$payload['impact_key'] = (string) ( $config['impact'][0]['level_key'] ?? '' );
	$r = $bulk->preview( $userId, $principalId, $payload );
	echo $row['category_key'], ' => ', json_encode( $r, JSON_UNESCAPED_UNICODE ), "\n";
}

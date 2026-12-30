<?php

declare(strict_types=1);

return [
	'routes' => [
		['name' => 'page#index', 'url' => '/', 'verb' => 'GET'],
		['name' => 'check#check', 'url' => '/check', 'verb' => 'POST'],
		['name' => 'check#forget', 'url' => '/results', 'verb' => 'DELETE'],
		['name' => 'contacts#books', 'url' => '/contacts/books', 'verb' => 'GET'],
		['name' => 'contacts#review', 'url' => '/contacts/review', 'verb' => 'POST'],
		['name' => 'contacts#card', 'url' => '/contacts/card', 'verb' => 'POST'],
		['name' => 'runs#index', 'url' => '/runs', 'verb' => 'GET'],
		['name' => 'runs#contacts', 'url' => '/runs/contacts', 'verb' => 'POST'],
		['name' => 'runs#csv', 'url' => '/runs/csv', 'verb' => 'POST'],
		['name' => 'runs#show', 'url' => '/runs/{id}', 'verb' => 'GET'],
		['name' => 'runs#start', 'url' => '/runs/{id}/start', 'verb' => 'POST'],
		['name' => 'runs#cancel', 'url' => '/runs/{id}', 'verb' => 'DELETE'],
		['name' => 'runs#results', 'url' => '/runs/{id}/results', 'verb' => 'GET'],
		['name' => 'forms#index', 'url' => '/forms', 'verb' => 'GET'],
		['name' => 'forms#save', 'url' => '/forms/{formId}', 'verb' => 'PUT'],
		['name' => 'forms#remove', 'url' => '/forms/{formId}', 'verb' => 'DELETE'],
		['name' => 'forms#answers', 'url' => '/forms/{formId}/answers', 'verb' => 'GET'],
		['name' => 'forms#again', 'url' => '/forms/{formId}/answers/{answerId}', 'verb' => 'POST'],
		['name' => 'admin#save', 'url' => '/admin', 'verb' => 'PUT'],
		['name' => 'admin#test', 'url' => '/admin/test', 'verb' => 'POST'],
	],
];

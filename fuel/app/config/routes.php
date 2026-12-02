<?php
return array(
	'_404_'   => 'error/404',

	// 以下は書かなくても URL からコントローラに振り分けられるが、どの URL があるかを一覧するために書く
	'auth/register' => 'auth/register',
	'auth/login'    => 'auth/login',
	'auth/logout'   => 'auth/logout',

	'api/boards' => 'api/boards/index',
	'api/boards/(:num)' => 'api/boards/item/$1',
);

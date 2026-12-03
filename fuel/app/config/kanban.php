<?php
/**
 * 選考ステージの色の設定。
 *
 * 選考ステージの名前と順番は statuses テーブルが持ち、ここは色だけを持つ。
 * Tailwind はこのファイルからもクラス名を探すので、クラス名は省略せずに書く（tailwind/input.css の @source）。
 *
 * dot：ボード一覧の件数の前に付ける点と、積み上げバー
 */
return array(
	'status_styles' => array(
		1 => array('dot' => 'bg-stage-screening'),
		2 => array('dot' => 'bg-stage-first'),
		3 => array('dot' => 'bg-stage-final'),
		4 => array('dot' => 'bg-stage-offer'),
		5 => array('dot' => 'bg-stage-closed'),
	),

	// statuses に行を足したのに、ここに色を足し忘れたときの色
	'default_status_style' => array('dot' => 'bg-faint'),
);

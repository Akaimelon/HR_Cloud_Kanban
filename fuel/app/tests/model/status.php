<?php

/**
 * Model_Status のテスト。statuses はマイグレーションの初期データ（1〜5）を使う。
 *
 * @group App
 */
class Test_Model_Status extends TestCase
{
	public function test_選考ステージは表示順に並ぶ()
	{
		$titles = array_column(Model_Status::find_all(), 'title');

		$this->assertSame(array('書類選考', '一次面接', '最終面接', '内定', '不採用・辞退'), $titles);
	}
}

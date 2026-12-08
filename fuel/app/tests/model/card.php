<?php

/**
 * Model_Card のテスト。
 * 各テストはトランザクションの中で動かし、終わったらロールバックしてテーブルを元に戻す。
 *
 * @group App
 */
class Test_Model_Card extends TestCase
{
	/** @var int */
	protected $user_id;

	/** @var int */
	protected $other_user_id;

	/** @var int */
	protected $board_id;

	protected function setUp()
	{
		parent::setUp();
		DB::start_transaction();

		$this->user_id = Model_User::create('taro@example.com', 'correct-password');
		$this->other_user_id = Model_User::create('hanako@example.com', 'correct-password');
		$this->assertNotNull($this->user_id, 'テスト用のユーザーを作れなかった（同じメールアドレスが残っている？）');
		$this->assertNotNull($this->other_user_id, 'テスト用のユーザーを作れなかった（同じメールアドレスが残っている？）');
		$this->board_id = Model_Board::create($this->user_id, 'エンジニア採用');
	}

	protected function tearDown()
	{
		DB::rollback_transaction();
		parent::tearDown();
	}

	/**
	 * ロールバックだけが例外を出す接続に差し替えて $fn を実行し、投げられた例外を返す
	 *
	 * 接続が切れたときのようにロールバックが失敗する状態は、本物の DB では1つの接続の中で作れないため。
	 * Kanban\CardMover のテストにも同じものがある（テストのファイルどうしでクラスを共有できないため）
	 */
	protected function catch_with_failing_rollback(callable $fn)
	{
		$name = Config::get('db.active');
		$real = Database_Connection::$instances[$name];
		$fake = new class($real) extends Database_MySQLi_Connection {
			public function __construct(Database_MySQLi_Connection $real)
			{
				// 同じ mysqli の接続とトランザクションの深さを引き継ぎ、ロールバック以外は本物と同じに動かす
				foreach (get_object_vars($real) as $key => $value)
				{
					$this->$key = $value;
				}
			}

			public function rollback_transaction($rollback_all = true)
			{
				throw new RuntimeException('ロールバックに失敗した（テスト用）');
			}

			public function hand_back(Database_MySQLi_Connection $real)
			{
				// 差し替えている間の start・commit・rollback は、写した深さだけを変えるため。戻さないと、本物の深さと DB に残った SAVEPOINT が合わなくなる
				$real->_transaction_depth = $this->_transaction_depth;
				// 破棄されるときの disconnect() が、本物と共有している接続を close() しないため
				$this->_connection = null;
			}
		};
		Database_Connection::$instances[$name] = $fake;

		try
		{
			$fn();
		}
		catch (Throwable $e)
		{
			return $e;
		}
		finally
		{
			// tearDown のロールバックは本物の接続で行い、外側のトランザクションごとテストのデータを戻す
			$fake->hand_back($real);
			Database_Connection::$instances[$name] = $real;
		}

		$this->fail('例外が投げられなかった');
	}

	/**
	 * boards の UPDATE（Model_Board::touch()）だけが例外を出す接続に差し替えて $fn を実行し、投げられた例外を返す
	 *
	 * カードを書いた後に接続が切れたときのように、touch() だけが失敗する状態は本物の DB では作れないため。
	 * 差し替え方は catch_with_failing_rollback() と同じ
	 */
	protected function catch_with_failing_touch(callable $fn)
	{
		$name = Config::get('db.active');
		$real = Database_Connection::$instances[$name];
		$fake = new class($real) extends Database_MySQLi_Connection {
			public function __construct(Database_MySQLi_Connection $real)
			{
				foreach (get_object_vars($real) as $key => $value)
				{
					$this->$key = $value;
				}
			}

			public function query($type, $sql, $as_object)
			{
				if ($type === DB::UPDATE and strpos($sql, '`boards`') !== false)
				{
					throw new RuntimeException('ボードの更新に失敗した（テスト用）');
				}

				return parent::query($type, $sql, $as_object);
			}

			public function hand_back(Database_MySQLi_Connection $real)
			{
				$real->_transaction_depth = $this->_transaction_depth;
				$this->_connection = null;
			}
		};
		Database_Connection::$instances[$name] = $fake;

		try
		{
			$fn();
		}
		catch (Throwable $e)
		{
			return $e;
		}
		finally
		{
			$fake->hand_back($real);
			Database_Connection::$instances[$name] = $real;
		}

		$this->fail('例外が投げられなかった');
	}

	public function test_作成したカードを取得できる()
	{
		$id = Model_Card::create($this->board_id, $this->user_id, 2, '山田太郎', '経験3年');

		$card = Model_Card::find($id, $this->user_id);

		$this->assertSame($this->board_id, (int) $card['board_id']);
		$this->assertSame(2, (int) $card['status_id']);
		$this->assertSame('山田太郎', $card['title']);
		$this->assertSame('経験3年', $card['memo']);
	}

	public function test_作成すると列の一番下に入る()
	{
		$first = Model_Card::create($this->board_id, $this->user_id, 1, '1人目', null);
		$second = Model_Card::create($this->board_id, $this->user_id, 1, '2人目', null);
		$other_column = Model_Card::create($this->board_id, $this->user_id, 2, '別の列', null);

		$this->assertSame(0, (int) Model_Card::find($first, $this->user_id)['sort_order']);
		$this->assertSame(1, (int) Model_Card::find($second, $this->user_id)['sort_order']);
		$this->assertSame(0, (int) Model_Card::find($other_column, $this->user_id)['sort_order']);
	}

	public function test_作成に失敗すると元の例外を投げる()
	{
		$this->expectException(Database_Exception::class);

		// statuses にない列なので、INSERT が外部キー違反になる
		Model_Card::create($this->board_id, $this->user_id, 99, '応募者', null);
	}

	public function test_ロールバックも失敗したら元の例外を投げる()
	{
		$e = $this->catch_with_failing_rollback(function () {
			Model_Card::create($this->board_id, $this->user_id, 99, '応募者', null);
		});

		// ロールバックの例外に置き換わると、外部キー違反という元の原因がログに残らない
		$this->assertInstanceOf(Database_Exception::class, $e);
	}

	public function test_他人のボードには作成できない()
	{
		$others_board = Model_Board::create($this->other_user_id, '他人のボード');

		$this->assertNull(Model_Card::create($others_board, $this->user_id, 1, '山田太郎', null));
		$this->assertSame(array(), Model_Card::find_by_board($others_board, $this->other_user_id));
	}

	public function test_ロックを待つ間にボードが削除されていたら作成せずnull()
	{
		$result = $this->run_with_before_lock(
			function () { DB::delete('boards')->where('id', '=', $this->board_id)->execute(); },
			function () { return Model_Card::create($this->board_id, $this->user_id, 1, '山田太郎', null); }
		);

		// INSERT まで進むと、外部キー違反の例外になる
		$this->assertNull($result);
	}

	public function test_一覧は列ごとに上から順に並ぶ()
	{
		$b1 = Model_Card::create($this->board_id, $this->user_id, 2, 'B1', null);
		$a1 = Model_Card::create($this->board_id, $this->user_id, 1, 'A1', null);
		$a2 = Model_Card::create($this->board_id, $this->user_id, 1, 'A2', null);

		$ids = array_map('intval', array_column(Model_Card::find_by_board($this->board_id, $this->user_id), 'id'));

		$this->assertSame(array($a1, $a2, $b1), $ids);
	}

	public function test_他人のボードのカードは一覧に出ない()
	{
		Model_Card::create($this->board_id, $this->user_id, 1, '山田太郎', null);

		$this->assertSame(array(), Model_Card::find_by_board($this->board_id, $this->other_user_id));
	}

	public function test_他人のカードは取得できない()
	{
		$id = Model_Card::create($this->board_id, $this->user_id, 1, '山田太郎', null);

		$this->assertNull(Model_Card::find($id, $this->other_user_id));
	}

	public function test_存在しないカードは取得できない()
	{
		$this->assertNull(Model_Card::find(999999, $this->user_id));
	}

	public function test_編集すると応募者名とメモと更新日時が変わる()
	{
		$id = Model_Card::create($this->board_id, $this->user_id, 1, '古い名前', '古いメモ');
		$this->set_card_updated_at($id, '2026-01-01 00:00:00');

		Model_Card::update($id, $this->user_id, '新しい名前', '新しいメモ');

		$card = Model_Card::find($id, $this->user_id);
		$this->assertSame('新しい名前', $card['title']);
		$this->assertSame('新しいメモ', $card['memo']);
		$this->assertNotSame('2026-01-01 00:00:00', $card['updated_at']);
	}

	public function test_他人のカードは編集できない()
	{
		$id = Model_Card::create($this->board_id, $this->user_id, 1, '山田太郎', null);

		$result = Model_Card::update($id, $this->other_user_id, '書き換え', null);

		$this->assertSame('山田太郎', Model_Card::find($id, $this->user_id)['title']);
		// 呼び出し元は false を見て404を返すため
		$this->assertFalse($result);
	}

	public function test_ボードの更新日時を変えられなければ編集を戻す()
	{
		$id = Model_Card::create($this->board_id, $this->user_id, 1, '山田太郎', null);

		$e = $this->catch_with_failing_touch(function () use ($id) {
			Model_Card::update($id, $this->user_id, '書き換え', null);
		});

		$this->assertInstanceOf(RuntimeException::class, $e);
		// カードだけが変わると、ボード一覧の並び（更新日時の新しい順）と食い違うため
		$this->assertSame('山田太郎', Model_Card::find($id, $this->user_id)['title']);
	}

	public function test_カードを削除できる()
	{
		$id = Model_Card::create($this->board_id, $this->user_id, 1, '山田太郎', null);

		Model_Card::delete($id, $this->user_id);

		$this->assertNull(Model_Card::find($id, $this->user_id));
	}

	public function test_ボードの更新日時を変えられなければ削除を戻す()
	{
		$id = Model_Card::create($this->board_id, $this->user_id, 1, '山田太郎', null);

		$e = $this->catch_with_failing_touch(function () use ($id) {
			Model_Card::delete($id, $this->user_id);
		});

		$this->assertInstanceOf(RuntimeException::class, $e);
		$this->assertNotNull(Model_Card::find($id, $this->user_id));
	}

	/**
	 * @dataProvider provide_writes
	 */
	public function test_ロックを待つ間にカードが削除されていたら何も変えずfalse($operation)
	{
		$id = Model_Card::create($this->board_id, $this->user_id, 1, '山田太郎', null);
		$this->set_board_updated_at('2026-01-01 00:00:00');

		$result = $this->run_with_before_lock(
			function () use ($id) { DB::delete('cards')->where('id', '=', $id)->execute(); },
			function () use ($operation, $id) { return $this->write_card($operation, $id); }
		);

		$this->assertFalse($result);
		// 何も書いていないのに更新日時が変わると、ボード一覧の並びが変わってしまう
		$this->assertSame('2026-01-01 00:00:00', Model_Board::find_by_owner($this->user_id)[0]['updated_at']);
	}

	/**
	 * @dataProvider provide_writes
	 */
	public function test_ロックを待つ間にボードが削除されていたらfalse($operation)
	{
		$id = Model_Card::create($this->board_id, $this->user_id, 1, '山田太郎', null);

		$result = $this->run_with_before_lock(
			function () { DB::delete('boards')->where('id', '=', $this->board_id)->execute(); },
			function () use ($operation, $id) { return $this->write_card($operation, $id); }
		);

		$this->assertFalse($result);
	}

	public function provide_writes()
	{
		return array(
			'編集' => array('update'),
			'削除' => array('delete'),
		);
	}

	public function test_他人のカードは削除されない()
	{
		$id = Model_Card::create($this->board_id, $this->user_id, 1, '山田太郎', null);

		$result = Model_Card::delete($id, $this->other_user_id);

		$this->assertNotNull(Model_Card::find($id, $this->user_id));
		$this->assertFalse($result);
	}

	/**
	 * @dataProvider provide_operations
	 */
	public function test_カードを操作するとボードの更新日時が変わる($operation)
	{
		$id = Model_Card::create($this->board_id, $this->user_id, 1, '山田太郎', null);
		$this->set_board_updated_at('2026-01-01 00:00:00');

		switch ($operation)
		{
			case 'create':
				Model_Card::create($this->board_id, $this->user_id, 1, '2人目', null);
				break;
			case 'update':
				Model_Card::update($id, $this->user_id, '山田花子', null);
				break;
			case 'delete':
				Model_Card::delete($id, $this->user_id);
				break;
		}

		$board = Model_Board::find_by_owner($this->user_id)[0];
		$this->assertNotSame('2026-01-01 00:00:00', $board['updated_at']);
	}

	public function provide_operations()
	{
		return array(
			'作成' => array('create'),
			'編集' => array('update'),
			'削除' => array('delete'),
		);
	}

	/**
	 * @return bool  Model_Card::update() / delete() の戻り値
	 */
	protected function write_card($operation, $card_id)
	{
		return $operation === 'update'
			? Model_Card::update($card_id, $this->user_id, '書き換え', null)
			: Model_Card::delete($card_id, $this->user_id);
	}

	/**
	 * ボードのロック（FOR UPDATE）の直前に1回だけ $before を実行する接続に差し替えて、$fn の戻り値を返す
	 *
	 * 権限の確認を通った後、ロックを待つ間に別のタブで削除される状態は、1つの接続のテストでは順番に起こせないため。
	 * 差し替え方は catch_with_failing_rollback() と同じ
	 */
	protected function run_with_before_lock(callable $before, callable $fn)
	{
		$name = Config::get('db.active');
		$real = Database_Connection::$instances[$name];
		$fake = new class($real, $before) extends Database_MySQLi_Connection {
			private $before;

			public function __construct(Database_MySQLi_Connection $real, callable $before)
			{
				foreach (get_object_vars($real) as $key => $value)
				{
					$this->$key = $value;
				}
				$this->before = $before;
			}

			public function query($type, $sql, $as_object)
			{
				if ($this->before and strpos($sql, 'FOR UPDATE') !== false)
				{
					$before = $this->before;
					// $before の中の SQL もこの接続を通るので、2回目を呼ばないよう先に消す
					$this->before = null;
					$before();
				}

				return parent::query($type, $sql, $as_object);
			}

			public function hand_back(Database_MySQLi_Connection $real)
			{
				$real->_transaction_depth = $this->_transaction_depth;
				$this->_connection = null;
			}
		};
		Database_Connection::$instances[$name] = $fake;

		try
		{
			return $fn();
		}
		finally
		{
			$fake->hand_back($real);
			Database_Connection::$instances[$name] = $real;
		}
	}

	/**
	 * 更新日時が変わったことを確かめるため、過去の日時に書き換える（操作は現在時刻を入れるので、同じ秒だと差が出ない）
	 */
	protected function set_card_updated_at($card_id, $datetime)
	{
		DB::update('cards')->value('updated_at', $datetime)->where('id', '=', $card_id)->execute();
	}

	/**
	 * set_card_updated_at() と同じ理由で、ボードの更新日時を書き換える
	 */
	protected function set_board_updated_at($datetime)
	{
		DB::update('boards')->value('updated_at', $datetime)->where('id', '=', $this->board_id)->execute();
	}
}

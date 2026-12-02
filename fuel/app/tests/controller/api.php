<?php

/**
 * API（JSON）に、画面が送らない形の本文が届いたときのテスト。
 * 配列などを文字列として扱うと Notice・Warning になり500になっていたので、422になることを確かめる。
 *
 * @group App
 */
class Test_Controller_Api extends TestCase
{
	/**
	 * @var int
	 */
	protected $board_id;

	protected function setUp()
	{
		parent::setUp();
		DB::start_transaction();
		Session::destroy();

		$user_id = Model_User::create('taro@example.com', 'correct-password');
		$this->assertNotNull($user_id, 'テスト用のユーザーを作れなかった（同じメールアドレスが残っている？）');
		Guard::login($user_id);

		$this->board_id = Model_Board::create($user_id, 'ボード');
		$this->assertNotNull($this->board_id);

		$_SERVER['HTTP_X_CSRF_TOKEN'] = Security::fetch_token();
	}

	protected function tearDown()
	{
		unset($_SERVER['HTTP_X_CSRF_TOKEN']);
		Session::destroy();
		DB::rollback_transaction();
		parent::tearDown();
	}

	public function test_ボード名が文字列なら作成できる()
	{
		$this->assertSame(201, $this->send_json('POST', 'api/boards', '{"title":"新卒採用"}'));
	}

	public function test_ボード名が配列なら422()
	{
		$this->assertSame(422, $this->send_json('POST', 'api/boards', '{"title":["x"]}'));
	}

	public function test_ボード名が真偽値なら422()
	{
		$this->assertSame(422, $this->send_json('POST', 'api/boards', '{"title":true}'));
	}

	public function test_本文がオブジェクトでないJSONなら422()
	{
		$this->assertSame(422, $this->send_json('POST', 'api/boards', '"abc"'));
	}

	public function test_ボード名の変更で名前がオブジェクトなら422()
	{
		$this->assertSame(422, $this->send_json('PUT', 'api/boards/'.$this->board_id, '{"title":{"a":"x"}}'));
	}

	/**
	 * @param  string $method
	 * @param  string $uri
	 * @param  string $body  JSON の本文
	 * @return int  HTTPステータスコード
	 */
	protected function send_json($method, $uri, $body)
	{
		return $this->send_json_response($method, $uri, $body)->status;
	}

	/**
	 * @param  string $method
	 * @param  string $uri
	 * @param  string $body  JSON の本文
	 * @return Response
	 */
	protected function send_json_response($method, $uri, $body)
	{
		static::forget_request_state($body);

		try
		{
			return Request::forge($uri, true, $method)->execute()->response();
		}
		catch (HttpJsonException $e)
		{
			return $e->response();
		}
		finally
		{
			static::forget_request_state(null);
		}
	}

	/**
	 * テストは1つのプロセスで何度も送るため、Input が覚えている前の本文を消し、次の本文に差し替える。
	 * CLI では php://input に本文を入れられないので、Input が読んだあとの値を書き換える
	 *
	 * @param string|null $body
	 */
	protected static function forget_request_state($body)
	{
		$values = array('php_input' => $body, 'json' => null, 'input' => null);
		foreach ($values as $property => $value)
		{
			$prop = new ReflectionProperty('Input', $property);
			$prop->setAccessible(true);
			$prop->setValue($value);
		}

		$prop = new ReflectionProperty('Fieldset', '_instances');
		$prop->setAccessible(true);
		$prop->setValue(array());
	}
}

<?php
/**
 * 応募（cards テーブル）のモデル。1枚のカードが1人の応募者の1ポジションへの応募にあたる。
 *
 * カードを操作してよいかは、カードが入っているボードの Model_Board::can_access() で判定する。
 * カード側で別の条件を持たず、判定をボードの1か所にまとめるため。
 */
class Model_Card
{
	/**
	 * 応募者名とメモの最大文字数。APIの入力チェックと画面の maxlength・文字数の表示で同じ値を使うため、ここだけに書く。
	 * 応募者名は cards.title の varchar(100) に合わせる
	 */
	const TITLE_MAX_LENGTH = 100;
	const MEMO_MAX_LENGTH = 1000;

	/**
	 * ボードのカードを、列ごと・列の上から順に取得する
	 *
	 * @param  int $board_id
	 * @param  int $user_id
	 * @return array  各行は id・status_id・title・memo・sort_order・created_at・updated_at。操作できないボードなら空配列
	 */
	public static function find_by_board($board_id, $user_id)
	{
		if ( ! Model_Board::can_access($board_id, $user_id))
		{
			return array();
		}

		return \DB::select('id', 'status_id', 'title', 'memo', 'sort_order', 'created_at', 'updated_at')
			->from('cards')
			->where('board_id', '=', $board_id)
			->order_by('status_id')
			->order_by('sort_order')
			// sort_order が重なったときも、読むたびに並びが変わらないよう id の順に並べる
			->order_by('id')
			->execute()
			->as_array();
	}

	/**
	 * カードを1件取得する
	 *
	 * 存在しないカードも他人のカードも null を返し、呼び出し元が区別せずに404を返せるようにする。
	 *
	 * @param  int $card_id
	 * @param  int $user_id
	 * @return array|null  id・board_id・status_id・title・memo・sort_order・created_at・updated_at
	 */
	public static function find($card_id, $user_id)
	{
		$card = \DB::select('id', 'board_id', 'status_id', 'title', 'memo', 'sort_order', 'created_at', 'updated_at')
			->from('cards')
			->where('id', '=', $card_id)
			->execute()
			->current();

		if ( ! $card or ! Model_Board::can_access($card['board_id'], $user_id))
		{
			return null;
		}

		return $card;
	}

	/**
	 * カードを指定した列の一番下に作成する
	 *
	 * @param  int         $board_id
	 * @param  int         $user_id
	 * @param  int         $status_id  呼び出し元で Model_Status::exists() を確かめておく
	 * @param  string      $title
	 * @param  string|null $memo
	 * @return int|null  作成したカードのID。操作できないボード、またはロックを待つ間に削除されたボードなら null
	 */
	public static function create($board_id, $user_id, $status_id, $title, $memo)
	{
		if ( ! Model_Board::can_access($board_id, $user_id))
		{
			return null;
		}

		\DB::start_transaction();
		try
		{
			$id = static::insert_locked($board_id, $status_id, $title, $memo);
			if ($id !== null)
			{
				\DB::commit_transaction();
			}
		}
		// \Exception だけだと、PHP 7 の \Error（TypeError など）が起きたときにロールバックされず、
		// トランザクションが開いたまま残るため、両方の親の \Throwable で受ける
		catch (\Throwable $e)
		{
			// 第2引数を false にすると、自分が始めた段だけを戻す。テストのように外側でトランザクションを始めていても、
			// 外側まで巻き込んで戻さないため。第1引数は接続名なので、false を1つだけ渡すと接続が見つからず例外になる
			try
			{
				\DB::rollback_transaction(null, false);
			}
			// 接続が切れているときなどはロールバックも例外を出す。それを投げると元の $e（失敗の原因）が消えるため、
			// ログに残すだけにして $e を投げ直す。$e は投げ直せばエラーハンドラーがログに書くので、ここでは書かない
			catch (\Throwable $rollback_error)
			{
				\Log::error('ロールバックに失敗した: '.$rollback_error);
			}
			throw $e;
		}

		// 何も書かずに抜けるときの rollback を try の中で行うと、それが失敗したときに上の catch がもう一度 rollback し、
		// 二重に戻そうとするため、try の外で1回だけ行う
		if ($id === null)
		{
			\DB::rollback_transaction(null, false);
		}

		return $id;
	}

	/**
	 * ボードをロックしてから、カードを列の一番下に INSERT し、ボードの更新日時を変える。トランザクションは create() が持つ
	 *
	 * @param  int         $board_id
	 * @param  int         $status_id
	 * @param  string      $title
	 * @param  string|null $memo
	 * @return int|null  作成したカードのID。ロックを待つ間に削除されたボードなら null（何も書かない）
	 */
	protected static function insert_locked($board_id, $status_id, $title, $memo)
	{
		// 同じ列に同時に作成されると、両方が同じ MAX を読んで sort_order が重なるため
		if ( ! Model_Board::lock($board_id))
		{
			// そのまま INSERT すると外部キー違反で500になるため
			return null;
		}

		// 空の列では MAX が NULL になるので、-1 に置き換えて 0 から始める
		$next = \DB::select(\DB::expr('COALESCE(MAX(sort_order), -1) + 1 AS next'))
			->from('cards')
			->where('board_id', '=', $board_id)
			->where('status_id', '=', $status_id)
			->execute()
			->get('next');

		list($id) = \DB::insert('cards')
			->set(array(
				'board_id'   => $board_id,
				'status_id'  => $status_id,
				'title'      => $title,
				'memo'       => $memo,
				'sort_order' => $next,
				'created_at' => \DB::expr('NOW()'),
				'updated_at' => \DB::expr('NOW()'),
			))
			->execute();

		Model_Board::touch($board_id);

		return (int) $id;
	}
}

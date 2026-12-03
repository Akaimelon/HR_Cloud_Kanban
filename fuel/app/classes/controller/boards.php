<?php
class Controller_Boards extends Controller_Base
{
	public function get_index()
	{
		$this->template->title = 'ボード一覧';
		// JSで件数の色分けに使うので、JSONにして渡す（ビューに渡すときにHTML用にエスケープされる）
		$this->template->content = \View::forge('boards/index', array(
			'statuses_json' => json_encode($this->statuses(), JSON_UNESCAPED_UNICODE),
		));

		return $this->template;
	}

	/**
	 * 選考ステージに、画面で使う色のクラスを付けて返す
	 *
	 * @return array  各行は id・title・dot
	 */
	protected function statuses()
	{
		\Config::load('kanban', true);
		$statuses = array();
		foreach (Model_Status::find_all() as $status)
		{
			$style = \Config::get('kanban.status_styles.'.$status['id'], \Config::get('kanban.default_status_style'));
			$statuses[] = array(
				'id'    => (int) $status['id'],
				'title' => $status['title'],
			) + $style;
		}

		return $statuses;
	}
}

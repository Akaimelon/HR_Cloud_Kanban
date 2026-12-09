/**
 * ボード一覧とカンバン画面で共通に使う、画面の部品と API の呼び出し。
 * knockout より後、boards.js・board.js より前に読み込む。
 */
(function () {
	'use strict';

	/**
	 * <dialog> の開閉を observable で切り替える。
	 * showModal() で開くのは、Esc で閉じる・後ろの画面を操作させない・後ろを暗くする、をブラウザに任せるため。
	 * Esc で閉じたときも observable を false に戻し、画面の状態とずれないようにする
	 */
	ko.bindingHandlers.modal = {
		init: function (element, valueAccessor) {
			element.addEventListener('close', function () {
				const open = valueAccessor();
				if (open()) {
					open(false);
				}
			});
		},
		update: function (element, valueAccessor) {
			const open = ko.unwrap(valueAccessor());
			if (open && !element.open) {
				element.showModal();
			} else if (!open && element.open) {
				element.close();
			}
		}
	};

	/**
	 * 削除の確認ダイアログ（views/_confirm_dialog.php）の状態。
	 * window.confirm を使わないのは、見た目を画面に揃えるためと、
	 * ブラウザの自動操作（Claude in Chrome）が本物のダイアログで止まらないようにするため
	 */
	function Confirmation() {
		const self = this;
		let onAccept = null;

		self.open = ko.observable(false);
		self.title = ko.observable('');
		self.message = ko.observable('');

		self.ask = function (title, message, accept) {
			self.title(title);
			self.message(message);
			onAccept = accept;
			self.open(true);
		};

		self.accept = function () {
			self.open(false);
			onAccept();
		};

		self.cancel = function () {
			self.open(false);
		};
	}

	/**
	 * 画面下に出す通知（views/_toast.php）の状態。
	 * 移動や削除など、入力欄のない操作の失敗を知らせるために使う
	 */
	function Toast() {
		const self = this;

		self.message = ko.observable('');

		self.show = function (message) {
			self.message(message);
		};

		self.close = function () {
			self.message('');
		};
	}

	/**
	 * callApi() が自分で作った失敗。message は画面にそのまま出せる文。
	 * 専用の型にするのは、logError() でこれと callApi() が想定していない例外（書き間違いの TypeError など）を見分けるため
	 */
	class ApiError extends Error {
		constructor(message, cause) {
			super(message, { cause: cause });
			this.name = 'ApiError';
		}
	}

	/**
	 * 読み込み・保存の失敗をコンソールに出す。出す条件を画面ごとに写すとずれるので、ここ1か所で決める。
	 * ApiError で cause のないもの（入力エラー・サーバーのエラー）は出さない。入力エラーは画面の文で足り、
	 * サーバーのエラー（HTML のエラー画面を含む）はステータスが Network タブに残るため。
	 * cause は外側の文と並べて出す。cause を展開しないと見せないコンソールでも、原因が見えるようにするため。
	 * ApiError でない例外は、callApi() が想定していない失敗なので必ず出す
	 */
	function logError(error) {
		if (!(error instanceof ApiError)) {
			console.error(error);
		} else if (error.cause) {
			console.error(error.message, error.cause);
		}
	}

	/**
	 * 失敗はどれも、画面にそのまま出せるメッセージの ApiError で reject する。
	 * 呼び出し側が、通信エラーか入力エラーかを区別せずに error.message を表示できるようにするため。
	 * 開発者向けの原因は、ここではコンソールに出さず error.cause に付けて渡す。
	 * 出すのは受け取った側の1か所（logError()）にし、1つの失敗がコンソールに2回出ないようにするため
	 */
	function callApi(method, url, body) {
		const csrfMeta = document.querySelector('meta[name="csrf-token"]');
		const csrfToken = csrfMeta === null ? null : csrfMeta.getAttribute('content');
		// template.php を使わない画面で読み込んだときも、同期の例外にせず reject する。
		// 同期で投げると呼び出し側の then に届かず、createSave では saving が true のまま戻らなくなるため。
		// content が抜けているときも止める。そのまま送ると "null" や空のトークンで 403 になり、原因がわからなくなるため。
		// サーバーがトークンを確かめない GET も止める。読み込みだけ通すと、一覧は出るのに保存だけ失敗する画面になり、かえって原因に気づきにくいため
		if (!csrfToken) {
			// meta がなければ template.php を使っていない画面、content が空ならトークンの書き出しか作成が原因。開発者が探す場所を分ける
			const cause = new Error(csrfMeta === null
				? '<meta name="csrf-token"> がありません。template.php を使う画面で読み込んでください'
				: '<meta name="csrf-token"> の content が空です。template.php の content に Security::fetch_token() の値が入っているか確かめてください');
			return Promise.reject(new ApiError('エラーが発生しました。時間をおいてもう一度お試しください', cause));
		}
		const options = {
			method: method,
			credentials: 'same-origin',
			headers: { 'Accept': 'application/json', 'X-CSRF-Token': csrfToken }
		};
		if (body !== undefined) {
			options.headers['Content-Type'] = 'application/json';
			options.body = JSON.stringify(body);
		}

		return fetch(url, options)
			// 画面には決まった文を出すため、CSP や CORS で止められたときなどの元の原因は cause に残す
			.catch(function (error) {
				throw new ApiError('通信に失敗しました。ネットワークを確認してください', error);
			})
			.then(function (response) {
				// ボードの削除は 204（本文なし）を返す。読むと失敗するので読まずに成功にする。
				// {} にするのは、成功の処理で data.board を見ても落ちないようにするため
				if (response.status === 204) {
					return {};
				}
				return response.json()
					.catch(function (error) {
						// 成功なのに JSON でない（途中で切れた・プロキシの HTML など）ときは失敗にする。
						// {} で成功にすると、成功の処理の中で data.boards などが落ち、読み込み中のまま止まるため
						if (response.ok) {
							throw new ApiError('エラーが発生しました。時間をおいてもう一度お試しください', error);
						}
						// サーバーのエラー画面（HTML）が返ってきたときも、同じメッセージで扱うため
						return {};
					})
					.then(function (data) {
						if (!response.ok) {
							// 本文が null のときも決まった文にする。data.error のままだと TypeError になり、英語のエンジンの文が画面に出るため
							throw new ApiError((data && data.error) || 'エラーが発生しました。時間をおいてもう一度お試しください');
						}
						return data;
					});
			});
	}

	/**
	 * 保存の処理（save(request, onSuccess, onFailure)）を作る。
	 * 保存中に別の操作を受け付けると、画面とサーバーの状態がずれるため、1つずつ送る。
	 * afterSuccess は、画面ごとに成功のたびにしたいこと（カンバン画面の更新日時など）を渡す。応答の本文を受け取る
	 */
	function createSave(saving, toast, afterSuccess) {
		return function (request, onSuccess, onFailure) {
			if (saving()) {
				return;
			}
			saving(true);
			toast.close();

			// 失敗の処理は then の2つ目に渡し、保存の失敗だけを受け取る。
			// .catch にすると成功の処理の中の例外まで受け取り、保存できたのにカードを元の位置に戻してしまう。
			// 成功の処理の例外は握りつぶさず、コンソールに出す（finally は例外をそのまま先へ流す）
			request()
				.then(function (data) {
					onSuccess(data);
					if (afterSuccess) {
						afterSuccess(data);
					}
				}, function (error) {
					logError(error);
					onFailure(error.message);
				})
				.finally(function () { saving(false); });
		};
	}

	window.KanbanUi = {
		Confirmation: Confirmation,
		Toast: Toast,
		callApi: callApi,
		createSave: createSave,
		logError: logError,

		/**
		 * ボードの削除の確認に出す説明。ボード一覧とカンバン画面で同じ文にするため、ここで作る
		 */
		boardDeleteMessage: function (cardCount) {
			// 0枚のときに「カード0枚も一緒に」と出すと不自然なため、文を変える
			return cardCount > 0
				? 'このボードのカード' + cardCount + '枚も一緒に削除され、元に戻せません。'
				: '削除すると元に戻せません。';
		},

		/**
		 * 「2026-11-12 21:40:00」を「11/12 21:40」にする。
		 * 年度ごとにボードを分ける使い方なので、年は出さない
		 */
		formatDateTime: function (value) {
			return value.slice(5, 7) + '/' + value.slice(8, 10) + ' ' + value.slice(11, 16);
		}
	};
})();

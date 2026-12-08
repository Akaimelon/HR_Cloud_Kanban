(function () {
	'use strict';

	const root = document.getElementById('board');
	const apiUrl = root.getAttribute('data-api-url');
	const boardApiUrl = root.getAttribute('data-board-api-url');
	const boardsUrl = root.getAttribute('data-boards-url');
	// 列ごとにカードを分けるため、サーバーが出した選考ステージの id を使う
	const statuses = JSON.parse(root.getAttribute('data-statuses'));
	const callApi = KanbanUi.callApi;

	function CardItem(data) {
		const self = this;

		self.id = data.id;
		self.title = ko.observable(data.title);
		self.memo = ko.observable(data.memo);
		self.updatedAt = ko.observable(data.updated_at);
		self.updatedLabel = ko.pureComputed(function () {
			return KanbanUi.formatDateTime(self.updatedAt());
		});
	}

	function Column() {
		this.cards = ko.observableArray([]);
	}

	function BoardViewModel() {
		const self = this;

		// 列はサーバーが出したHTMLにあるので、その status_id から列を作る
		self.columns = {};
		statuses.forEach(function (status) {
			self.columns[status.id] = new Column();
		});

		self.title = ko.observable(root.getAttribute('data-title'));
		self.updatedAt = ko.observable(root.getAttribute('data-updated-at'));
		self.updatedLabel = ko.pureComputed(function () {
			return KanbanUi.formatDateTime(self.updatedAt());
		});
		self.total = ko.pureComputed(function () {
			return statuses.reduce(function (sum, status) {
				return sum + self.columns[status.id].cards().length;
			}, 0);
		});

		self.saving = ko.observable(false);
		self.loaded = ko.observable(false);
		self.loadFailed = ko.observable(false);
		self.confirmation = new KanbanUi.Confirmation();
		self.toast = new KanbanUi.Toast();

		// ボード名を変えるとボードの更新日時も新しくなるので、成功したら見出しの表示も進める。
		// ブラウザの時計を使うと、時計やタイムゾーンがサーバーとずれたときに再読み込みの後と表示が変わるため、サーバーが返した値を出す。
		// ボードの削除は本文がなく、すぐ一覧へ移るので何もしない
		const save = KanbanUi.createSave(self.saving, self.toast, function (data) {
			if (data.board) {
				self.updatedAt(data.board.updated_at);
			}
		});

		// 失敗の処理は then の2つ目に渡し、読み込みの失敗だけを受け取る（createSave と同じ）。
		// .catch にすると列にカードを積む処理の中の例外まで、英語のメッセージのままトーストに出てしまう。
		// その例外は受け取らず、ブラウザがコンソールに出すのに任せる
		self.load = function () {
			callApi('GET', apiUrl)
				.then(function (data) {
					// サーバーは列ごと・上から順に返すので、順に積めば列の中の並びも保たれる
					data.cards.forEach(function (card) {
						self.columns[card.status_id].cards.push(new CardItem(card));
					});
					self.loaded(true);
				}, function (error) {
					KanbanUi.logError(error);
					self.loadFailed(true);
					self.toast.show(error.message);
				});
		};

		// ---- ボード名の変更・ボードの削除 ----

		self.renaming = ko.observable(false);
		self.draftTitle = ko.observable('');
		self.renameError = ko.observable('');

		self.startRename = function () {
			self.draftTitle(self.title());
			self.renameError('');
			self.renaming(true);
		};

		self.cancelRename = function () {
			self.renaming(false);
		};

		self.saveTitle = function () {
			self.renameError('');
			save(
				function () { return callApi('PUT', boardApiUrl, { title: self.draftTitle() }); },
				function (data) {
					self.title(data.board.title);
					document.title = data.board.title + ' | 採用カンバン';
					self.renaming(false);
				},
				self.renameError
			);
		};

		self.deleteBoard = function () {
			if (self.saving()) {
				return;
			}
			self.confirmation.ask(
				'ボード「' + self.title() + '」を削除しますか？',
				KanbanUi.boardDeleteMessage(self.total()),
				function () {
					save(
						function () { return callApi('DELETE', boardApiUrl); },
						function () { window.location.href = boardsUrl; },
						self.toast.show
					);
				}
			);
		};
	}

	const viewModel = new BoardViewModel();
	ko.applyBindings(viewModel, root);
	viewModel.load();
})();

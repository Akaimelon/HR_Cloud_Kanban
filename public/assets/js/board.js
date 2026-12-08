(function () {
	'use strict';

	const root = document.getElementById('board');
	const apiUrl = root.getAttribute('data-api-url');
	const cardApiUrl = root.getAttribute('data-card-api-url');
	const boardApiUrl = root.getAttribute('data-board-api-url');
	const boardsUrl = root.getAttribute('data-boards-url');
	// 選考ステージ（id・title・dot・chip）。カードを列に分けるのと、モーダルに名前と色を出すのに使うため、サーバーが出したものを使う
	const statuses = JSON.parse(root.getAttribute('data-statuses'));
	// 応募者名の上限。入力チェックと同じ値をサーバーから受け取り、JSに数を書かない
	const cardTitleMax = Number(root.getAttribute('data-card-title-max'));
	const callApi = KanbanUi.callApi;

	function CardItem(data) {
		const self = this;

		self.id = data.id;
		self.statusId = data.status_id;
		self.title = ko.observable(data.title);
		self.memo = ko.observable(data.memo);
		self.updatedAt = ko.observable(data.updated_at);
		self.updatedLabel = ko.pureComputed(function () {
			return KanbanUi.formatDateTime(self.updatedAt());
		});
	}

	function Column(status) {
		this.statusId = status.id;
		this.status = status;
		this.cards = ko.observableArray([]);
	}

	/**
	 * カードの作成・編集のモーダルの状態。
	 * card が null なら作成、カードが入っていればそのカードの編集
	 */
	function CardDialog(firstColumn) {
		const self = this;

		self.open = ko.observable(false);
		self.card = ko.observable(null);
		self.column = ko.observable(firstColumn);
		// 保存に失敗したとき、カードの表示を変えずに入力だけを残すため、カードとは別に持つ
		self.title = ko.observable('');
		self.memo = ko.observable('');
		self.error = ko.observable('');
		self.status = ko.pureComputed(function () {
			return self.column().status;
		});

		// 作成と編集で同じモーダルを使い、文言だけを切り替える
		self.isEdit = ko.pureComputed(function () {
			return self.card() !== null;
		});
		self.heading = ko.pureComputed(function () {
			return self.isEdit() ? 'カードを編集' : 'カードを作成';
		});
		self.submitLabel = ko.pureComputed(function () {
			return self.isEdit() ? '保存' : '作成';
		});
		self.statusLabel = ko.pureComputed(function () {
			return self.isEdit() ? '選考ステージ' : '追加する列';
		});
		// 選考ステージはモーダルでは変えられないので、変え方と、どの列に入るかを添える
		self.statusHint = ko.pureComputed(function () {
			return self.isEdit()
				? 'ボード上でカードをドラッグして変更します'
				: '押した「カードを追加」の列に入ります。上部のボタンからは' + firstColumn.status.title + 'に入ります';
		});
		self.titleCounter = ko.pureComputed(function () {
			return self.title().length + ' / ' + cardTitleMax;
		});
	}

	function BoardViewModel() {
		const self = this;

		// 列はサーバーが出したHTMLにあるので、その status_id から列を作る
		self.columns = {};
		statuses.forEach(function (status) {
			self.columns[status.id] = new Column(status);
		});
		self.firstColumn = self.columns[statuses[0].id];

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
		self.dialog = new CardDialog(self.firstColumn);
		self.confirmation = new KanbanUi.Confirmation();
		self.toast = new KanbanUi.Toast();

		// カードやボード名を変えるとボードの更新日時も新しくなるので、成功したら見出しの表示も進める。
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

		// ---- カードの作成・編集・削除（モーダル） ----

		function cardUrl(card) {
			return cardApiUrl + '/' + card.id;
		}

		self.openCreate = function (column) {
			self.dialog.card(null);
			self.dialog.column(column);
			self.dialog.title('');
			self.dialog.memo('');
			self.dialog.error('');
			self.dialog.open(true);
		};

		self.openEdit = function (card) {
			self.dialog.card(card);
			self.dialog.column(self.columns[card.statusId]);
			self.dialog.title(card.title());
			self.dialog.memo(card.memo() || '');
			self.dialog.error('');
			self.dialog.open(true);
		};

		self.closeDialog = function () {
			self.dialog.open(false);
		};

		self.saveDialog = function () {
			const card = self.dialog.card();
			self.dialog.error('');

			if (card === null) {
				const column = self.dialog.column();
				save(
					function () {
						return callApi('POST', apiUrl, {
							title: self.dialog.title(),
							memo: self.dialog.memo(),
							status_id: column.statusId
						});
					},
					function (data) {
						// サーバーは列の一番下に作るので、画面でも末尾に足す
						column.cards.push(new CardItem(data.card));
						self.dialog.open(false);
					},
					self.dialog.error
				);
				return;
			}

			save(
				function () {
					return callApi('PUT', cardUrl(card), { title: self.dialog.title(), memo: self.dialog.memo() });
				},
				function (data) {
					// 前後の空白を除くなど、サーバーが整えた値を表示する
					card.title(data.card.title);
					card.memo(data.card.memo);
					card.updatedAt(data.card.updated_at);
					self.dialog.open(false);
				},
				self.dialog.error
			);
		};

		self.deleteCard = function () {
			const card = self.dialog.card();
			if (self.saving()) {
				return;
			}
			// 確認ダイアログはカードのモーダルの上に重ねて開き、キャンセルしたらモーダルに戻れるようにする
			self.confirmation.ask(
				'カード「' + card.title() + '」を削除しますか？',
				'メモも含めて削除され、元に戻せません。',
				function () {
					self.dialog.open(false);
					save(
						function () { return callApi('DELETE', cardUrl(card)); },
						function () { self.columns[card.statusId].cards.remove(card); },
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

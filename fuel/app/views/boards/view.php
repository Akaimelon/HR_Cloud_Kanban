<?php // ボード名・応募者名・メモは利用者の入力なので、HTMLとして出さないよう text バインディングで表示する ?>
<main id="board"
	data-api-url="<?php echo Uri::create('api/boards/'.$board['id'].'/cards'); ?>"
	data-board-api-url="<?php echo Uri::create('api/boards/'.$board['id']); ?>"
	data-boards-url="<?php echo Uri::create('boards'); ?>"
	data-title="<?php echo $board['title']; ?>"
	data-updated-at="<?php echo $board['updated_at']; ?>"
	data-statuses="<?php echo $statuses_json; ?>"
	class="mx-auto flex w-full max-w-[1440px] flex-1 flex-col gap-[18px] px-6 pt-5 pb-12">
	<nav aria-label="パンくずリスト" class="flex min-w-0 items-center gap-2 text-[13px] text-muted">
		<a href="<?php echo Uri::create('boards'); ?>" class="flex-none text-primary no-underline hover:text-primary-dark">ボード一覧</a>
		<span aria-hidden="true">/</span>
		<span data-bind="text: title" class="truncate"></span>
	</nav>

	<div class="flex flex-wrap items-end justify-between gap-4">
		<div class="flex min-w-0 flex-col gap-1.5">
			<!-- ko ifnot: renaming -->
				<div class="flex items-center gap-1.5">
					<h1 data-bind="text: title" class="m-0 text-[26px] font-bold tracking-[0.01em] break-all"></h1>
					<button type="button" aria-label="ボード名を変更" data-bind="click: startRename, disable: saving"
						class="inline-flex size-9 flex-none cursor-pointer items-center justify-center rounded-lg text-muted hover:bg-white disabled:cursor-default disabled:opacity-50">
						<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"></path><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"></path></svg>
					</button>
				</div>
			<!-- /ko -->
			<!-- ko if: renaming -->
				<form data-bind="submit: saveTitle" class="flex w-[min(640px,100%)] flex-col gap-1.5">
					<div class="flex items-center gap-2">
						<input type="text" maxlength="<?php echo Model_Board::TITLE_MAX_LENGTH; ?>" aria-label="ボード名"
							data-bind="textInput: draftTitle, hasFocus: true"
							class="min-h-11 min-w-0 flex-1 rounded-lg border border-field bg-white px-3 py-2 text-lg font-bold text-ink focus:border-primary focus:outline-none">
						<button type="submit" data-bind="disable: saving"
							class="inline-flex min-h-11 cursor-pointer items-center rounded-lg bg-primary px-4 text-sm font-bold text-white hover:bg-primary-dark disabled:cursor-default disabled:opacity-50">保存</button>
						<button type="button" data-bind="click: cancelRename, disable: saving"
							class="inline-flex min-h-11 cursor-pointer items-center rounded-lg border border-field bg-white px-4 text-sm text-ink hover:bg-canvas disabled:cursor-default disabled:opacity-50">キャンセル</button>
					</div>
					<p role="alert" data-bind="visible: renameError, text: renameError" style="display: none;" class="m-0 text-[12.5px] text-danger"></p>
				</form>
			<!-- /ko -->
			<p class="m-0 text-[13px] text-muted"><span data-bind="text: total"></span>名 ・ 最終更新 <span data-bind="text: updatedLabel"></span></p>
		</div>
		<?php // カードの読み込みに成功するまで、削除を押せなくする。削除の確認に出すカードの枚数が、読み込むまで分からないため ?>
		<div class="flex flex-wrap gap-2.5">
			<button type="button" data-bind="click: deleteBoard, disable: saving() || !loaded()"
				class="inline-flex min-h-11 cursor-pointer items-center rounded-lg border border-field bg-white px-4 text-sm text-danger hover:bg-danger-tint disabled:cursor-default disabled:opacity-50">ボードを削除</button>
		</div>
	</div>

	<?php // トーストを閉じた後も、列が空なのは「カードがない」からではなく読み込めなかったからだと分かるように残す ?>
	<p role="alert" data-bind="visible: loadFailed" style="display: none;"
		class="m-0 rounded-xl border-[1.5px] border-dashed border-faint px-4 py-3 text-center text-sm text-danger">
		カードを読み込めませんでした。画面を再読み込みしてください。
	</p>

	<?php // 列を狭くするとカードの文字が読めなくなるため、狭い画面では列を縮めずに横スクロールにする。
		// 最小幅を200pxにするのは、ノートPC（横1280px前後）で5列が横スクロールなしで1画面に収まるようにするため ?>
	<div class="overflow-x-auto pb-1.5">
		<?php // 列の数は statuses テーブルの行数で決まるので、クラスに固定せずに数を入れる ?>
		<div class="grid items-start gap-4" style="grid-template-columns: repeat(<?php echo count($statuses); ?>, minmax(200px, 1fr));">
			<?php foreach ($statuses as $status): ?>
				<section aria-label="<?php echo $status['title']; ?>" data-status-id="<?php echo $status['id']; ?>"
					data-bind="with: columns[<?php echo $status['id']; ?>]">
					<div class="flex min-h-[560px] flex-col gap-2.5 rounded-xl border border-line bg-column p-3">
						<div class="flex items-center justify-between px-1 pt-0.5 pb-1">
							<h2 class="m-0 flex items-center gap-2 text-sm font-bold <?php echo $status['heading']; ?>">
								<span aria-hidden="true" class="inline-block size-2.5 rounded-full <?php echo $status['dot']; ?>"></span><?php echo $status['title']; ?>
							</h2>
							<span data-bind="text: cards().length"
								class="min-w-3 rounded-full border border-line bg-white px-[9px] py-px text-center text-xs font-bold text-muted"></span>
						</div>

						<ul data-bind="foreach: cards" class="m-0 flex list-none flex-col gap-2.5 p-0">
							<li class="flex flex-col gap-1.5 rounded-[10px] border border-line bg-white px-3 pt-3 pb-2.5 shadow-[0_1px_2px_rgba(16,24,40,0.06)]">
								<div class="flex items-start justify-between gap-2">
									<h3 data-bind="text: title" class="m-0 text-sm leading-[1.45] font-bold break-all"></h3>
								</div>
								<p data-bind="visible: memo, text: memo" class="m-0 text-[12.5px] leading-[1.65] break-all whitespace-pre-line text-ink-soft"></p>
								<div class="flex items-center gap-[5px] pt-0.5 text-[11.5px] text-muted">
									<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 7v5l3 2"></path></svg>
									<span data-bind="text: updatedLabel"></span>
								</div>
							</li>
						</ul>
					</div>
				</section>
			<?php endforeach; ?>
		</div>
	</div>

	<?php echo render('_confirm_dialog'); ?>
	<?php echo render('_toast'); ?>
</main>

<?php echo Asset::js(array('knockout-3.5.1.js', 'ui.js', 'board.js')); ?>

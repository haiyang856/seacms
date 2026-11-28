/*!
 * SeaCMS · Modern Theme Layer (v2.0) — 渐进增强脚本
 * 仅做增强，不替换任何既有功能；所有选择器均与模板中的 DOM 契约对应。
 */
(function (window, $) {
	'use strict';

	if (!$) { return; }

	var Modern = {
		/* 顶栏滚动阴影 */
		Header: function () {
			var $top = $('#header-top');
			if (!$top.length) { return; }
			var ticking = false;
			$(window).on('scroll', function () {
				if (ticking) { return; }
				ticking = true;
				window.requestAnimationFrame(function () {
					$top.toggleClass('mt-stuck', $(window).scrollTop() > 10);
					ticking = false;
				});
			});
		},

		/* 下拉面板：点击外部 / 滚动时收起（用 class 而非 inline style，避免破坏 hover 展开） */
		Dropdown: function () {
			$(document).on('click', function (e) {
				if ($(e.target).closest('.dropdown-hover').length) { return; }
				$('.dropdown-hover.mt-dd-hide').removeClass('mt-dd-hide');
			});
			$(window).on('scroll', function () {
				$('.dropdown-hover.mt-dd-hide').removeClass('mt-dd-hide');
			});
		},

		/* 图片加载失败时降级为纯色块，避免破图 */
		Img: function () {
			$(document).on('error', 'img', function () {
				$(this).addClass('mt-img-broken').attr('src', '');
			});
		},

		/* 移动端底部导航：按当前路径高亮 */
		Tabbar: function () {
			var $bar = $('.myui-nav__tabbar');
			if (!$bar.length) { return; }
			var path = window.location.pathname.toLowerCase();
			$bar.find('.item').each(function () {
				var key = String($(this).data('match') || '').toLowerCase();
				if (!key) { return; }
				var hit = key === '/' ? (path === '/' || path === '') : (path.indexOf(key) !== -1);
				$(this).toggleClass('active', hit);
			});
		},

		/* 评分为 5 分制：源数据若为 10 分制（>5）则折算为 5 分制 */
		Score: function () {
			var toFive = function (v) {
				v = parseFloat(v);
				if (isNaN(v) || v <= 5) { return v; }
				return Math.round(v * 5) / 10;
			};
			var words = function (v) {
				if (v > 4) { return '力荐'; }
				if (v > 3) { return '推荐'; }
				if (v > 2) { return '还行'; }
				if (v > 1) { return '较差'; }
				if (v > 0) { return '很差'; }
				return '';
			};

			/* 海报角标：X.X分 */
			$('.pic-tag, .mt-hero__score').each(function () {
				var m = $.trim($(this).text()).match(/^(\d+(?:\.\d+)?)分$/);
				if (!m) { return; }
				var raw = parseFloat(m[1]);
				var v = toFive(raw);
				if (v !== raw) { $(this).text(v.toFixed(1) + '分'); }
			});

			/* 详情页评分：数值 + 星星 + 评价词 */
			var $rating = $('#rating');
			if (!$rating.length) { return; }
			var $branch = $rating.find('.branch');
			var raw = parseFloat($.trim($branch.text()));
			if (isNaN(raw)) { return; }
			var v = toFive(raw);
			window.mtScoreAvg = v;
			if (v === raw) { return; }
			$branch.text(v.toFixed(1));
			$rating.find('ul.rating li').each(function (i) {
				var n = i + 1;
				var cls = n <= v ? 'fa-star' : (n - 0.5 <= v ? 'fa-star-half-o' : 'fa-star-o');
				$(this).find('.fa').removeClass('fa-star fa-star-half-o fa-star-o').addClass(cls);
			});
			$rating.find('#ratewords').text(words(v));
		}
	};

	$(function () {
		Modern.Header();
		Modern.Dropdown();
		Modern.Img();
		Modern.Tabbar();
		Modern.Score();
	});
})(window, window.jQuery);

# SeaCMS 仓库同步计划（2026-12-20）

> 对比基准：`origin/main` @ `9a4923a5ad4eb155c5d71d6053fb4c474b99ca23 2026-12-20 18:37:31 +0800 chore: 清理仓库中已废弃的旧资源与历史文件`。
> 本地源目录：`/Applications/ServBay/www/servbay`。
> 映射规则：本地 `woshidawang/` ↔ 仓库 `admin/`，与历史 `zzz/` 完全同一逻辑；仓库中不得出现 `woshidawang/` 或 `zzz/` 目录。
> 状态：**仅制定计划，未复制、未暂存、未提交、未推送，也未修改本地真实配置。** 发布副本 `/tmp/seacms-publish` 已停留在上述基准提交用于比对。
> 上一批删除：`9a4923a`（126 个废弃旧资源与历史文件）已提交并推送；本清单已按当前本地与远端状态重新自动生成。

## 一、数量汇总

| 范围 | 数量 | 说明 |
|---|---:|---|
| 更新已有代码/模板/资源 | 315 | 见第二部分；不含 `.gitignore` |
| 新增代码/模板/资源 | 62 | 见第三部分 |
| 配置合并/脱敏更新 | 2 | `data/admin/app.php`、`data/admin/player_ads.php`，见第四部分 |
| 配置脱敏新增 | 4 | `meiliserach.php`、`redis.php`、`player_badge.php`、`player_parse.php` |
| 版本信息正常更新 | 1 | `data/admin/ver.json`（版本时间与更新内容已变化） |
| 规则文件更新（待确认） | 1 | `.gitignore`，见第四部分 4.5 |
| 仓库删除候选 | 2 | 见第五部分 |
| 保留仓库但本地缺失 | 1 | 不删除，见第七部分 |
| 本地排除（不上传） | 190 | 见第八部分 |

上传目标合计：**更新 315 + 新增 62 + 配置/版本 7 + 规则文件 1 = 385 个**；删除目标 **2 个**。

> 说明：`data/admin/dm.php`、`pay.php`、`sso.php` 仅有本地运行值差异，`ai.php`、`weixin.php`、`playerKinds.xml` 按固定规则排除，均沿用仓库已脱敏版本，不计入上传目标。

## 二、主清单：更新已有文件（315）

以下文件本地与仓库内容不同，按源路径复制到发布副本对应目标路径（`woshidawang/` 开头的源路径映射到 `admin/`）。

### 后台文件（本地源目录为 `woshidawang/`，上传目标为 `admin/`）（78）

- [ ] `admin/admin_ai.php`
- [ ] `admin/admin_ajax.php`
- [ ] `admin/admin_app.php`
- [ ] `admin/admin_collect.php`
- [ ] `admin/admin_collect_news.php`
- [ ] `admin/admin_comment.php`
- [ ] `admin/admin_comment_news.php`
- [ ] `admin/admin_config.php`
- [ ] `admin/admin_config_mark.php`
- [ ] `admin/admin_credits.php`
- [ ] `admin/admin_cron.php`
- [ ] `admin/admin_database.php`
- [ ] `admin/admin_datarelate.php`
- [ ] `admin/admin_dist_commission.php`
- [ ] `admin/admin_dist_inc.php`
- [ ] `admin/admin_dist_user.php`
- [ ] `admin/admin_dist_withdraw.php`
- [ ] `admin/admin_dm.php`
- [ ] `admin/admin_hyzlog.php`
- [ ] `admin/admin_isapi.php`
- [ ] `admin/admin_jqtype.php`
- [ ] `admin/admin_makehtml2.php`
- [ ] `admin/admin_manager.php`
- [ ] `admin/admin_members.php`
- [ ] `admin/admin_memberslist.php`
- [ ] `admin/admin_netpay.php`
- [ ] `admin/admin_news.php`
- [ ] `admin/admin_pay.php`
- [ ] `admin/admin_paylog.php`
- [ ] `admin/admin_ping.php`
- [ ] `admin/admin_player.php`
- [ ] `admin/admin_plus.php`
- [ ] `admin/admin_pseudo.php`
- [ ] `admin/admin_reslib.php`
- [ ] `admin/admin_reslib2.php`
- [ ] `admin/admin_safe_xss.php`
- [ ] `admin/admin_sso.php`
- [ ] `admin/admin_tempvideo.php`
- [ ] `admin/admin_topic.php`
- [ ] `admin/admin_topic_news.php`
- [ ] `admin/admin_topic_vod.php`
- [ ] `admin/admin_type.php`
- [ ] `admin/admin_type_news.php`
- [ ] `admin/admin_update.php`
- [ ] `admin/admin_v_mod.php`
- [ ] `admin/admin_video.php`
- [ ] `admin/admin_vpaylog.php`
- [ ] `admin/admin_webgather.php`
- [ ] `admin/admin_zyk.php`
- [ ] `admin/api.php`
- [ ] `admin/config.php`
- [ ] `admin/ebak/ChangeDb.php`
- [ ] `admin/ebak/ChangePath.php`
- [ ] `admin/ebak/ChangeTable.php`
- [ ] `admin/ebak/DownZip.php`
- [ ] `admin/ebak/ReData.php`
- [ ] `admin/ebak/class/combakfun.php`
- [ ] `admin/ebak/class/config.php`
- [ ] `admin/ebak/class/connect.php`
- [ ] `admin/ebak/class/db_sql.php`
- [ ] `admin/ebak/class/db_sqli.php`
- [ ] `admin/ebak/class/functions.php`
- [ ] `admin/ebak/class/mysql8_compat.php`
- [ ] `admin/ebak/inc/footer.php`
- [ ] `admin/ebak/lang/dbchar.php`
- [ ] `admin/ebak/lang/gbutf8/temp/eChangePath.php`
- [ ] `admin/ebak/lang/gbutf8/temp/eChangeTable.php`
- [ ] `admin/ebak/lang/gbutf8/temp/eDownZip.php`
- [ ] `admin/ebak/lang/gbutf8/temp/eReData.php`
- [ ] `admin/ebak/phome.php`
- [ ] `admin/ebak/phomebak.php`
- [ ] `admin/editor/php/file_manager_json.php`
- [ ] `admin/editor/php/upload_json.php`
- [ ] `admin/exit.php`
- [ ] `admin/img/style.css`
- [ ] `admin/inc_menu.php`
- [ ] `admin/index_body.php`
- [ ] `admin/login.php`

### 后台模板（本地源 `woshidawang/templets/`）（38）

- [ ] `admin/templets/admin_ads.htm`
- [ ] `admin/templets/admin_co_newstempdatabase.htm`
- [ ] `admin/templets/admin_co_tempdatabase.htm`
- [ ] `admin/templets/admin_collect.htm`
- [ ] `admin/templets/admin_collect_customercls.htm`
- [ ] `admin/templets/admin_collect_filters.htm`
- [ ] `admin/templets/admin_collect_list.htm`
- [ ] `admin/templets/admin_comment.htm`
- [ ] `admin/templets/admin_comment_news.htm`
- [ ] `admin/templets/admin_config.htm`
- [ ] `admin/templets/admin_cron.htm`
- [ ] `admin/templets/admin_database_import.htm`
- [ ] `admin/templets/admin_datarelate_result.htm`
- [ ] `admin/templets/admin_editplayer.htm`
- [ ] `admin/templets/admin_gbook.htm`
- [ ] `admin/templets/admin_info.htm`
- [ ] `admin/templets/admin_jqtype.htm`
- [ ] `admin/templets/admin_link.htm`
- [ ] `admin/templets/admin_members.htm`
- [ ] `admin/templets/admin_members_group.htm`
- [ ] `admin/templets/admin_memberslist.htm`
- [ ] `admin/templets/admin_news.htm`
- [ ] `admin/templets/admin_pay.htm`
- [ ] `admin/templets/admin_paylog.htm`
- [ ] `admin/templets/admin_player.htm`
- [ ] `admin/templets/admin_plus.htm`
- [ ] `admin/templets/admin_searchwords.htm`
- [ ] `admin/templets/admin_selflabel.htm`
- [ ] `admin/templets/admin_tempvideo.htm`
- [ ] `admin/templets/admin_topic.htm`
- [ ] `admin/templets/admin_topic_news.htm`
- [ ] `admin/templets/admin_topic_vod.htm`
- [ ] `admin/templets/admin_type.htm`
- [ ] `admin/templets/admin_type_news.htm`
- [ ] `admin/templets/admin_video_main.htm`
- [ ] `admin/templets/index.htm`
- [ ] `admin/templets/index_body.htm`
- [ ] `admin/templets/login.htm`

### 后台静态资源（本地源 `woshidawang/js/`）（3）

- [ ] `admin/js/e-icons.js`
- [ ] `admin/js/labelguide.js`
- [ ] `admin/js/main.js`

### 手机端 `app/mobile/`（29）

- [ ] `app/mobile/app-src/index.html`
- [ ] `app/mobile/app-src/package-lock.json`
- [ ] `app/mobile/app-src/package.json`
- [ ] `app/mobile/app-src/public/sw.js`
- [ ] `app/mobile/app-src/src/App.jsx`
- [ ] `app/mobile/app-src/src/api/client.js`
- [ ] `app/mobile/app-src/src/api/hooks.js`
- [ ] `app/mobile/app-src/src/components/DanmakuPanel.jsx`
- [ ] `app/mobile/app-src/src/components/Icons.jsx`
- [ ] `app/mobile/app-src/src/components/PosterCard.jsx`
- [ ] `app/mobile/app-src/src/components/SafeImage.jsx`
- [ ] `app/mobile/app-src/src/main.jsx`
- [ ] `app/mobile/app-src/src/pages/Channel.jsx`
- [ ] `app/mobile/app-src/src/pages/Detail.jsx`
- [ ] `app/mobile/app-src/src/pages/Guestbook.jsx`
- [ ] `app/mobile/app-src/src/pages/Home.jsx`
- [ ] `app/mobile/app-src/src/pages/Member.jsx`
- [ ] `app/mobile/app-src/src/pages/Mine.jsx`
- [ ] `app/mobile/app-src/src/pages/Play.jsx`
- [ ] `app/mobile/app-src/src/pages/Register.jsx`
- [ ] `app/mobile/app-src/src/pages/Topic.jsx`
- [ ] `app/mobile/app-src/src/pages/member/Lists.jsx`
- [ ] `app/mobile/app-src/src/styles/app.css`
- [ ] `app/mobile/app-src/src/utils/access.js`
- [ ] `app/mobile/app-src/src/utils/format.js`
- [ ] `app/mobile/app-src/src/utils/playerBridge.js`
- [ ] `app/mobile/app-src/sync-build.mjs`
- [ ] `app/mobile/index.html`
- [ ] `app/mobile/sw.js`

### TV 端 `app/tv/`（38）

- [ ] `app/tv/assets/tv-app.css`
- [ ] `app/tv/assets/tv-app.js`
- [ ] `app/tv/data/remote/index.php`
- [ ] `app/tv/image.php`
- [ ] `app/tv/index.html`
- [ ] `app/tv/remote.html`
- [ ] `app/tv/remote.php`
- [ ] `app/tv/search.php`
- [ ] `app/tv/tv-src/package-lock.json`
- [ ] `app/tv/tv-src/package.json`
- [ ] `app/tv/tv-src/src/App.jsx`
- [ ] `app/tv/tv-src/src/api/client.js`
- [ ] `app/tv/tv-src/src/components/AuthForms.jsx`
- [ ] `app/tv/tv-src/src/components/Icon.jsx`
- [ ] `app/tv/tv-src/src/components/LoginForm.jsx`
- [ ] `app/tv/tv-src/src/components/Modal.jsx`
- [ ] `app/tv/tv-src/src/components/PlaybackAccess.jsx`
- [ ] `app/tv/tv-src/src/components/RemotePairing.jsx`
- [ ] `app/tv/tv-src/src/components/TvDanmakuPanel.jsx`
- [ ] `app/tv/tv-src/src/components/VideoImage.jsx`
- [ ] `app/tv/tv-src/src/components/WebMemberQr.jsx`
- [ ] `app/tv/tv-src/src/context/AppContext.jsx`
- [ ] `app/tv/tv-src/src/hooks/useVideoFeed.js`
- [ ] `app/tv/tv-src/src/pages/Detail.jsx`
- [ ] `app/tv/tv-src/src/pages/Home.jsx`
- [ ] `app/tv/tv-src/src/pages/Library.jsx`
- [ ] `app/tv/tv-src/src/pages/MemberCenter.jsx`
- [ ] `app/tv/tv-src/src/pages/Player.jsx`
- [ ] `app/tv/tv-src/src/pages/Rank.jsx`
- [ ] `app/tv/tv-src/src/pages/Search.jsx`
- [ ] `app/tv/tv-src/src/pages/Settings.jsx`
- [ ] `app/tv/tv-src/src/styles-member.css`
- [ ] `app/tv/tv-src/src/styles.css`
- [ ] `app/tv/tv-src/src/utils/focus.js`
- [ ] `app/tv/tv-src/src/utils/imageCache.js`
- [ ] `app/tv/tv-src/src/utils/navigation.js`
- [ ] `app/tv/tv-src/src/utils/playerBridge.js`
- [ ] `app/tv/tv-src/src/utils/storage.js`

### App 其他 `app/`（1）

- [ ] `app/weixin/index.php`

### include 核心与模块（54）

- [ ] `include/ai.php`
- [ ] `include/ai_censor_api.php`
- [ ] `include/ajax.php`
- [ ] `include/ass.php`
- [ ] `include/check.admin.php`
- [ ] `include/class.smtp.php`
- [ ] `include/collection.class.php`
- [ ] `include/collection.func.php`
- [ ] `include/common.file.func.php`
- [ ] `include/common.func.php`
- [ ] `include/common.php`
- [ ] `include/crons/autocollect.php`
- [ ] `include/crons/autocollectnews.php`
- [ ] `include/crons/automakehtml.php`
- [ ] `include/crons/autoreslib.php`
- [ ] `include/danmaku.php`
- [ ] `include/dist/account.php`
- [ ] `include/dist/bootstrap.php`
- [ ] `include/dist/commission.php`
- [ ] `include/dist/config.php`
- [ ] `include/dist/stats.php`
- [ ] `include/dist/user.php`
- [ ] `include/dist/withdraw.php`
- [ ] `include/filter.inc.php`
- [ ] `include/ftp.class.php`
- [ ] `include/image.class.php`
- [ ] `include/inc/inc_fun_funAdmin.php`
- [ ] `include/json.php`
- [ ] `include/main.class.php`
- [ ] `include/main2.class.php`
- [ ] `include/messaging/code.php`
- [ ] `include/messaging/service.php`
- [ ] `include/messaging/sms.php`
- [ ] `include/mkhtml.func.php`
- [ ] `include/netpay/alipay.php`
- [ ] `include/netpay/config.php`
- [ ] `include/netpay/notify.php`
- [ ] `include/netpay/order.php`
- [ ] `include/oss/QiniuDriver.php`
- [ ] `include/oss/StorageBase.php`
- [ ] `include/oss/StorageManager.php`
- [ ] `include/oss/UploadService.php`
- [ ] `include/oss/Uploader.php`
- [ ] `include/play_access.php`
- [ ] `include/player_ads.php`
- [ ] `include/player_api.php`
- [ ] `include/scheck.php`
- [ ] `include/sql.class.php`
- [ ] `include/sso/config.php`
- [ ] `include/sso/http.php`
- [ ] `include/sso/providers.php`
- [ ] `include/updatesql.class.php`
- [ ] `include/uploadsafe.inc.php`
- [ ] `include/vdimgck.php`

### 会员中心 `member/`（23）

- [ ] `member/exit.php`
- [ ] `member/getpassword.php`
- [ ] `member/i.php`
- [ ] `member/inc/bootstrap.php`
- [ ] `member/inc/functions.php`
- [ ] `member/inc/member.class.php`
- [ ] `member/login.php`
- [ ] `member/modules/buy.php`
- [ ] `member/modules/comment.php`
- [ ] `member/modules/danmaku.php`
- [ ] `member/modules/err.php`
- [ ] `member/modules/favorite.php`
- [ ] `member/modules/guestbook.php`
- [ ] `member/modules/membership.php`
- [ ] `member/modules/recharge.php`
- [ ] `member/modules/reply.php`
- [ ] `member/modules/settings.php`
- [ ] `member/oauth.php`
- [ ] `member/reg.php`
- [ ] `member/s.php`
- [ ] `member/sendcode.php`
- [ ] `member/templets/default/danmaku.html`
- [ ] `member/templets/default/head.html`

### 前台模板 `templets/`（10）

- [ ] `templets/default/html/cascade.html`
- [ ] `templets/default/html/content.html`
- [ ] `templets/default/html/gbook.html`
- [ ] `templets/default/html/head.html`
- [ ] `templets/default/html/include.html`
- [ ] `templets/default/html/news.html`
- [ ] `templets/default/html/play.html`
- [ ] `templets/default/html/search.html`
- [ ] `templets/default/images/js/mytheme-cms.js`
- [ ] `templets/default/images/js/mytheme-ui.js`

### 评论接口 `comment/`（5）

- [ ] `comment/api/index.php`
- [ ] `comment/api/send.php`
- [ ] `comment/comment.html`
- [ ] `comment/images/style.css`
- [ ] `comment/js/base.js`

### 公共 JS 与播放器（6）

- [ ] `js/ai_censor.js`
- [ ] `js/common.js`
- [ ] `js/function.js`
- [ ] `js/play.js`
- [ ] `js/player/dm.html`
- [ ] `js/player/jiexi.html`

### 安装程序 `install/`（11）

- [ ] `install/config.cache.inc.php`
- [ ] `install/images/logo.png`
- [ ] `install/images/style.css`
- [ ] `install/index.php`
- [ ] `install/seacms.sql`
- [ ] `install/seacmsdata.sql`
- [ ] `install/templates/step-0.html`
- [ ] `install/templates/step-1.html`
- [ ] `install/templates/step-2.html`
- [ ] `install/templates/step-3.html`
- [ ] `install/templates/step-5.html`

### 附件和文档（2）

- [ ] `附件和文档/火车采集器模块接口/文章模块及接口/seacms_locoy_news.php`
- [ ] `附件和文档/火车采集器模块接口/视频模块及接口/seacms_locoy.php`

### 根目录文件（9）

- [ ] `ai_recommend.php`
- [ ] `comment.php`
- [ ] `err.php`
- [ ] `gbook.php`
- [ ] `index.php`
- [ ] `search.php`
- [ ] `so.php`
- [ ] `tag.php`
- [ ] `zyapi.php`

### article（1）

- [ ] `article/index.php`

### articlelist（1）

- [ ] `articlelist/index.php`

### detail（1）

- [ ] `detail/index.php`

### list（1）

- [ ] `list/index.php`

### news（1）

- [ ] `news/index.php`

### topic（1）

- [ ] `topic/index.php`

### topiclist（1）

- [ ] `topiclist/index.php`

### video（1）

- [ ] `video/index.php`

## 三、主清单：新增文件（62）

### 后台文件（本地源目录为 `woshidawang/`，上传目标为 `admin/`）（4）

- [ ] `admin/admin_meiliserach.php`
- [ ] `admin/admin_mute.php`
- [ ] `admin/admin_redis.php`
- [ ] `admin/admin_report.php`

### 后台模板（本地源 `woshidawang/templets/`）（2）

- [ ] `admin/templets/admin_meiliserach.htm`
- [ ] `admin/templets/admin_redis.htm`

### 手机端 `app/mobile/`（10）

- [ ] `app/mobile/app-src/src/components/WebPlayerStage.jsx`
- [ ] `app/mobile/app-src/src/styles/themes.css`
- [ ] `app/mobile/app-src/src/utils/safeArea.js`
- [ ] `app/mobile/app-src/src/utils/theme.js`
- [ ] `app/mobile/app-src/src/utils/wakeLock.js`
- [ ] `app/mobile/assets/dash.all.min-DcX5hAWz.js`
- [ ] `app/mobile/assets/flv-BER5dYqI.js`
- [ ] `app/mobile/assets/hls-BooDdyk7.js`
- [ ] `app/mobile/assets/index-CsFpM9eE.js`
- [ ] `app/mobile/assets/index-DmdhkdIK.css`

### TV 端 `app/tv/`（4）

- [ ] `app/tv/assets/tv-chunks/hls-BooDdyk7.js`
- [ ] `app/tv/tv-src/src/components/TvCommentsDrawer.jsx`
- [ ] `app/tv/tv-src/src/components/TvTextComposer.jsx`
- [ ] `app/tv/tv-src/src/components/WebPlayerStage.jsx`

### App 其他 `app/`（2）

- [ ] `app/php-bootstrap.php`
- [ ] `app/player/host.php`

### include 核心与模块（23）

- [ ] `include/admin_auth.php`
- [ ] `include/cache/file_driver.php`
- [ ] `include/cache/redis_driver.php`
- [ ] `include/cache/ttl.php`
- [ ] `include/crons/finance_reconcile.php`
- [ ] `include/crons/meili_sync.php`
- [ ] `include/crons/meili_worker.php`
- [ ] `include/db_transaction.php`
- [ ] `include/form_security.php`
- [ ] `include/interaction.php`
- [ ] `include/meili_search.php`
- [ ] `include/meiliserach.php`
- [ ] `include/member_auth.php`
- [ ] `include/member_session.php`
- [ ] `include/player_badge.php`
- [ ] `include/player_parse.php`
- [ ] `include/player_rules.php`
- [ ] `include/redis.func.php`
- [ ] `include/session_runtime.php`
- [ ] `include/state_store.php`
- [ ] `include/template_expr.php`
- [ ] `include/vip_purchase.php`
- [ ] `include/webscan.php`

### 评论接口 `comment/`（1）

- [ ] `comment/api/report.php`

### 公共 JS 与播放器（13）

- [ ] `js/artplayer/LICENSE-artplayer`
- [ ] `js/artplayer/artplayer-danmuku.min.js`
- [ ] `js/artplayer/artplayer.min.js`
- [ ] `js/artplayer/libs/LICENSE-dash.js`
- [ ] `js/artplayer/libs/LICENSE-flv.js`
- [ ] `js/artplayer/libs/LICENSE-hls.js`
- [ ] `js/artplayer/libs/dash.all.min.js`
- [ ] `js/artplayer/libs/flv.min.js`
- [ ] `js/artplayer/libs/hls.min.js`
- [ ] `js/artplayer/sea-ads.js`
- [ ] `js/artplayer/sea-danmaku.js`
- [ ] `js/artplayer/sea-playback.js`
- [ ] `js/artplayer/sea-player.css`

### 安装程序 `install/`（2）

- [ ] `install/templates/footer.html`
- [ ] `install/templates/header.html`

### 根目录文件（1）

- [ ] `robots.txt`

## 四、配置、版本与规则文件

### 4.1 需要结构合并/脱敏更新的配置（2）

1. `data/admin/app.php`（更新，必须结构合并）
   - 本地比仓库多 14 个 TV 字段：`app_about_tv_html`、`app_icon_tv`、`app_name_tv`、`app_notice_tv_close`、`app_notice_tv_gap`、`app_notice_tv_html`、`app_open_tv`、`app_splash_tv_close`、`app_splash_tv_countdown`、`app_splash_tv_duration`、`app_splash_tv_gap`、`app_splash_tv_image`、`app_splash_tv_link`、`app_url_tv`。
   - 仅在仓库脱敏版基础上合并字段结构与安全默认值：TV 总开关关闭，URL、关于、通知 HTML、图片和跳转地址清空。
   - 仓库已有的 `app_ad_top_code`、`app_ad_bottom_code`、`app_ad_play_video`、`app_ad_play_link`、`app_ad_play_skip` 5 个字段仍被代码读取，必须保留并保持安全默认值，不能因本地缺少而删除。
   - 禁止用本地文件整份覆盖仓库脱敏版。
2. `data/admin/player_ads.php`（更新，按现行代码生成空默认配置）
   - 本地含 5 条广告及内网地址、本地素材、链接、文字、ID、开关、统计和时间戳（包含内网 IP 与本地后台路径），全部不得上传。
   - 按 `include/player_ads.php` 的 `ads_default_config()` 生成：`ads = []`、`migrated_app_pre = 0`、`updated_at = 0`；不得复制本地广告条目。

### 4.2 新增脱敏默认配置（4）

| 文件 | 发布内容 |
|---|---|
| `data/admin/meiliserach.php` | 保留默认字段结构与渠道开关；`$meili_enabled = 'off'`，`$meili_api_key = ''`；不包含本地密钥、本地服务地址或运行时间 |
| `data/admin/redis.php` | 按 `include/redis.func.php` 的 `redis_opt_defaults()` 生成默认配置；本地文件无连接密码等凭据，但不得带入本地运行开关改动与时间戳 |
| `data/admin/player_badge.php` | 按 `include/player_badge.php` 的 `badge_default_config()` 生成：`enabled=0`、`image=''`、`link=''`、`position='tr'`、`width=10`、`opacity=90`、三端 `web/mobile/tv=1`、`updated_at=0`；不得使用本地内网图片地址 |
| `data/admin/player_parse.php` | 按 `include/player_parse.php` 的 `parse_default_config()` 生成：`interfaces=[]`、`updated_at=0`；不得上传本地第三方解析接口与时间戳 |

### 4.3 版本信息正常更新（1）

- [ ] `data/admin/ver.json`：本地与仓库 JSON 语义已不同（`time` 为 `1797755888` 对 `1797530999`，`info` 新增支付、定时任务、防刷等条目），本次应正常上传。保留远端现有格式风格，不提交纯缩进/转义变化。

### 4.4 有本地差异但不上传的配置

| 文件 | 处理 |
|---|---|
| `data/admin/dm.php`、`pay.php`、`sso.php` | 字段结构与仓库一致，仅本地运行值/凭据不同；保留仓库脱敏版 |
| `data/admin/ai.php`、`weixin.php` | 按固定排除规则不上传本地版本，保留仓库脱敏版 |
| `data/admin/playerKinds.xml` | 默认排除，除非本次明确点名 |
| `data/admin/dist.php`、`sms.php`、`smtp.php`、`msg.php`、`notify.php` 等 | 与仓库一致或仅本地运行值差异，不上传 |

### 4.5 规则文件更新（建议，待确认后随本次执行）

1. 仓库 `.gitignore`：本地 `.gitignore` 比仓库多出 `data/admin/playerKinds.xml` 忽略段；建议同步该忽略规则，并将「本地后台目录」注释与 `/zzz/` 条目更新为 `/woshidawang/`（历史 `zzz/` 同步忽略）。
2. 仓库 `.gitignore`：建议补充 `/update.php` 固定排除（一次性升级脚本，使用后自动删除；本地发布技能规则已加入该排除）。
3. 本地 `.trae/skills/seacms-publish/SKILL.md`：已更新为「`woshidawang/`（历史名 `zzz/`）→ `admin/`」映射规则，并加入 `/update.php` 固定排除与暂存检查目录名。该文件位于 `.trae/`，不进入仓库。
4. 本地帮助文档 `0website/` 与历史清单不随本次发布；已抽查待发布清单中无 `woshidawang` 路径泄露（本地 `player_ads.php` 的内网 `/zzz/` 路径会因 4.1 重置而不会上传）。

## 五、主清单：仓库删除候选（2）

以下文件仓库存在但本地已不存在，且核对本地代码、模板、样式与脚本无引用；建议从仓库删除。删除前确认替代文件已同步。

### 其他仓库多余数据文件（2）

- [ ] `data/admin/quickmenu-1.txt`
- [ ] `data/admin/updatelog.txt`

## 六、App 运行资源同步说明

- 手机端 `app/mobile/assets/`：新增 `dash.all.min-DcX5hAWz.js`、`flv-BER5dYqI.js`、`hls-BooDdyk7.js`、`index-CsFpM9eE.js`、`index-DmdhkdIK.css`；配套更新 `app/mobile/index.html`、`app/mobile/sw.js`；删除旧 `index-BWV3lOVt.css`、`index-CwcJI4jW.js`。
- TV 端 `app/tv/assets/`：新增 `tv-chunks/hls-BooDdyk7.js`；更新 `tv-app.js`、`tv-app.css`；配套更新 `app/tv/index.html`；`favicon.svg`、`tv-chunks/dash.all.min-BW6XyvJW.js`、`tv-chunks/flv-CM0VlRG6.js` 与仓库一致，无需重复上传。
- 源码 `app/mobile/app-src/`、`app/tv/tv-src/` 的改动已列入主清单。
- 不同步 `.mobile-build/`、`.tv-build/`、`app/android-shell/`、`app/tv/android-shell/`、Gradle、`build/`、APK、TBS 内核、`local.properties` 及所有 `.DS_Store`。

## 七、仓库有而本地缺失（3）

除第五部分 2 个删除候选外，保留 **1 个**文件：

- `data/cache/index.html`（缓存目录占位/防护文件，保留不动，不执行删除）

## 八、明确不进入本次同步的本地文件（190）

| 类别 | 数量 | 处理 |
|---|---:|---|
| 开发文档、技能、帮助文档与截图 | 156 | 排除，不上传 |
| `uploads/` 上传内容 | 12 | 排除，不上传 |
| 敏感或按规则排除的后台配置 | 6 | 排除，不上传 |
| Meilisearch 运行状态、锁与日志 | 4 | 排除，不上传 |
| `data/sessions/` Session 数据 | 4 | 排除，不上传 |
| `.DS_Store` | 3 | 排除，不上传 |
| 本地数据库/站点缓存/安装锁/固定排除文件 | 3 | 排除，不上传 |
| `data/api_guard.php` 含运行时密钥，禁止上传 | 1 | 排除，不上传 |
| 测试/QA/构建产物（含根目录生成的 `index.html`、`diy.html`、测试报告） | 1 | 排除，不上传 |

固定排除补充：`0website/`、`node_modules/`、`.DS_Store`、日志/缓存/临时文件、`data/sessions/` 全部文件、`data/admin/playerKinds.xml`（未点名时）、`js/seajump.js`、运行锁与迁移标记、`app/tv/data/remote/` 下扫码临时 PHP（仅保留仓库已有 `index.php` 等固定入口）、`js/player/ffm3u8.html`（按用户要求排除，本地已删除，不同步）。

## 九、执行步骤与验证（尚未执行）

1. 在 `/tmp/seacms-publish` 执行 `git fetch origin main`，确认工作副本干净、`HEAD` 与 `origin/main` 一致（当前基准 `9a4923a5ad4eb155c5d71d6053fb4c474b99ca23`）；如需更新只允许安全快进，禁止强推。
2. 按第二、三部分清单从本地复制到发布副本；复制 `woshidawang/` 时目标路径改写为 `admin/`，逐个文件显式复制并跳过 `.DS_Store`。
3. 仅发布副本中生成第四部分脱敏/合并配置；绝不覆盖本地真实配置；用独立 PHP 进程校验结构，只输出字段是否为空与语法结果，不打印密钥。
4. 删除仅针对第五部分 13 个路径；禁止无范围 `git add -A` 或 `git add .`，按路径逐项 `git add -- <paths>`，删除路径使用 `git add -A -- <paths>`。
5. 暂存后检查：`git diff --cached --name-status`、`git status --short`，确认无 `woshidawang/`、`zzz/`、`node_modules/`、`0website/`、`.DS_Store`、`data/sessions/`、`js/seajump.js`、运行锁/迁移标记/未点名 `playerKinds.xml`。
6. 语法与内容检查：修改/新增 PHP 执行 `php -l`，共享 JS 执行 `node --check`，XML/JSON 做结构校验；扫描暂存内容中的密钥、内网 IP、本地绝对路径和后台目录名，只报告文件名不输出秘密；检查文件模式变化与异常大文件。
7. 核验 `app/mobile/index.html`、`app/mobile/sw.js`、`app/tv/index.html` 引用的新 hash 资源均已暂存，旧 hash 删除与新资源同一批提交。
8. 建议按功能分批提交（可合并为一次提交）：播放器/弹幕/解析（`js/artplayer`、`js/player`、解析与角标配置）、Redis/Meilisearch 与运行态配置、会员/互动/审核/财务防刷、App 三端/微信入口、安装程序与模板/文档；提交说明使用 Conventional Commits，不体现本地后台目录、域名、账号或密钥。
9. 推送 `origin main` 后重新 `git fetch origin main`，确认 `HEAD` 与 `origin/main` 一致且副本干净；用 `git show origin/main:<path>` 抽查新增与关键配置，确认远端无 `woshidawang/`/`zzz/` 目录。

> 本计划文档位于 `.trae/documents/`，固定不发布。

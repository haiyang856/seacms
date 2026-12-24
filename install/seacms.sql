DROP TABLE IF EXISTS `sea_admin`;
CREATE TABLE `sea_admin` (
  `id` mediumint unsigned NOT NULL auto_increment,
  `name` varchar(20) NOT NULL default '',
  `password` varchar(255) NOT NULL default '',
  `logincount` smallint NOT NULL default '0',
  `loginip` varchar(45) NOT NULL default '',
  `logintime` int NOT NULL default '0',
  `groupid` smallint NOT NULL,
  `state` smallint NOT NULL default '1',
  PRIMARY KEY  (`id`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_arcrank`;
CREATE TABLE `sea_arcrank` (
  `id` smallint unsigned NOT NULL auto_increment,
  `rank` smallint NOT NULL default '0',
  `membername` char(20) NOT NULL default '',
  `adminrank` smallint NOT NULL default '0',
  `money` smallint unsigned NOT NULL default '500',
  `scores` mediumint NOT NULL default '0',
  `purviews` longtext,
  PRIMARY KEY  (`id`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_comment`;
CREATE TABLE `sea_comment` (
  `id` int unsigned NOT NULL auto_increment,
  `uid` mediumint unsigned NOT NULL default '0',
  `v_id` mediumint unsigned NOT NULL default '0',
  `typeid` smallint unsigned NOT NULL default '0',
  `username` char(20) NOT NULL default '',
  `ip` char(64) NOT NULL default '',
  `ischeck` smallint NOT NULL default '1',
  `dtime` int unsigned NOT NULL default '0',
  `msg` mediumtext,
  `m_type` int unsigned NOT NULL default '0',
  `reply` int unsigned NOT NULL default '0',
  `agree` int unsigned NOT NULL default '0',
  `anti` int unsigned NOT NULL default '0',
  `pic` char(255) NOT NULL default '',
  `vote` int unsigned NOT NULL default '0',
  `report_count` int unsigned NOT NULL default '0',
  `report_hidden` tinyint unsigned NOT NULL default '0',
  `hidden_reason` varchar(255) NOT NULL default '',
  PRIMARY KEY  (`id`),
  KEY `v_id` (`v_id`,`ischeck`),
  KEY `idx_vid_check_id` (`v_id`,`ischeck`,`id`),
  KEY `idx_ip_id` (`ip`,`id`),
  KEY `idx_mtype_hidden_vid` (`m_type`,`v_id`,`report_hidden`,`ischeck`,`id`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_comment_report`;
CREATE TABLE `sea_comment_report` (
  `rid` bigint unsigned NOT NULL AUTO_INCREMENT,
  `cid` int unsigned NOT NULL DEFAULT 0,
  `m_type` tinyint unsigned NOT NULL DEFAULT 0,
  `v_id` int unsigned NOT NULL DEFAULT 0,
  `uid` int unsigned NOT NULL DEFAULT 0,
  `reporter_key` varchar(190) NOT NULL DEFAULT '',
  `reason` varchar(60) NOT NULL DEFAULT '',
  `detail` varchar(255) NOT NULL DEFAULT '',
  `ip` varchar(64) NOT NULL DEFAULT '',
  `status` tinyint NOT NULL DEFAULT 0,
  `addtime` int unsigned NOT NULL DEFAULT 0,
  `handle_time` int unsigned NOT NULL DEFAULT 0,
  `handle_admin` varchar(60) NOT NULL DEFAULT '',
  PRIMARY KEY (`rid`),
  UNIQUE KEY `uk_cid_reporter` (`cid`,`reporter_key`),
  KEY `idx_cid` (`cid`,`status`),
  KEY `idx_type_status` (`m_type`,`status`,`rid`),
  KEY `idx_uid` (`uid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_comment_vote`;
CREATE TABLE `sea_comment_vote` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `cid` int unsigned NOT NULL DEFAULT 0,
  `uid` int unsigned NOT NULL DEFAULT 0,
  `voter_key` varchar(191) NOT NULL DEFAULT '',
  `vote` tinyint NOT NULL DEFAULT 1,
  `addtime` int unsigned NOT NULL DEFAULT 0,
  `updatetime` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_cid_voter` (`cid`,`voter_key`(190)),
  KEY `idx_uid` (`uid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_content`;
CREATE TABLE `sea_content` (
  `v_id` mediumint unsigned NOT NULL default '0',
  `tid` smallint unsigned NOT NULL default '0',
  `body` longtext,
  PRIMARY KEY  (`v_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_count`;
CREATE TABLE `sea_count` (
  `id` int NOT NULL auto_increment,
  `userip` varchar(45) default NULL,
  `serverurl` varchar(255) default NULL,
  `updatetime` varchar(50) default NULL,
  PRIMARY KEY  (`id`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_co_cls`;
CREATE TABLE `sea_co_cls` (
  `id` mediumint unsigned NOT NULL auto_increment,
  `clsname` varchar(50) NOT NULL default '',
  `sysclsid` smallint unsigned NOT NULL default '0',
  `cotype` tinyint NOT NULL default '0',
  PRIMARY KEY  (`id`),
  KEY `sysclsid` (`sysclsid`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_co_config`;
CREATE TABLE `sea_co_config` (
  `cid` mediumint unsigned NOT NULL auto_increment,
  `cname` varchar(50) NOT NULL default '',
  `getlistnum` int NOT NULL default '0',
  `getconnum` int NOT NULL default '0',
  `cotype` tinyint NOT NULL default '0',
  PRIMARY KEY  (`cid`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_co_data`;
CREATE TABLE `sea_co_data` (
  `v_id` mediumint unsigned NOT NULL auto_increment,
  `tid` smallint unsigned NOT NULL default '0',
  `tname` char(60) NOT NULL default '',
  `v_name` varchar(120) NOT NULL default '',
  `v_state` int unsigned NOT NULL default '0',
  `v_pic` char(255) NOT NULL default '',
  `v_spic` char(255) NOT NULL default '',
  `v_gpic` char(255) NOT NULL default '',
  `v_hit` mediumint unsigned NOT NULL default '0',
  `v_money` smallint NOT NULL default '0',
  `v_rank` smallint NOT NULL default '0',
  `v_digg` smallint NOT NULL default '0',
  `v_tread` smallint NOT NULL default '0',
  `v_commend` smallint NOT NULL default '0',
  `v_wrong` smallint unsigned NOT NULL default '0',
  `v_director` varchar(200) NOT NULL default '',
  `v_enname` varchar(200) NOT NULL default '',
  `v_lang` varchar(200) NOT NULL default '',
  `v_actor` varchar(200) NOT NULL default '',
  `v_color` char(7) NOT NULL default '',
  `v_publishyear` char(20) NOT NULL default '0',
  `v_publisharea` char(20) NOT NULL default '',
  `v_addtime` int unsigned NOT NULL default '0',
  `v_topic` mediumint unsigned NOT NULL default '0',
  `v_note` char(30) NOT NULL default '',
  `v_tags` char(30) NOT NULL default '',
  `v_letter` char(3) NOT NULL default '',
  `v_from` char(255) NOT NULL default '',
  `v_inbase` enum('0','1') NOT NULL default '0',
  `v_des` mediumtext,
  `v_playdata` mediumtext,
  `v_downdata` mediumtext,
  `v_jq` mediumtext,
  `v_longtxt` mediumtext,
  PRIMARY KEY  (`v_id`),
  KEY `tid` (`v_rank`,`tid`,`v_commend`,`v_hit`),
  KEY `v_addtime` (`v_addtime`,`v_digg`,`v_tread`,`v_inbase`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_co_news`;
CREATE TABLE `sea_co_news` (
  `n_id` mediumint unsigned NOT NULL auto_increment,
  `tid` smallint unsigned NOT NULL default '0',
  `n_title` char(60) NOT NULL default '',
  `n_keyword` varchar(80) default NULL,
  `n_pic` char(255) NOT NULL default '',
  `n_hit` mediumint unsigned NOT NULL default '0',
  `n_author` varchar(80) default NULL,
  `n_addtime` int NOT NULL default '0',
  `n_letter` char(3) NOT NULL default '',
  `n_content` longtext,
  `n_outline` char(255) default NULL,
  `tname` char(60) NOT NULL default '',
  `n_from` char(50) NOT NULL default '',
  `n_inbase` enum('0','1') NOT NULL default '0',
  `n_entitle` varchar(100) default NULL,
  PRIMARY KEY  (`n_id`),
  KEY `tid` (`tid`,`n_hit`),
  KEY `v_addtime` (`n_inbase`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ;

DROP TABLE IF EXISTS `sea_co_filters`;
CREATE TABLE `sea_co_filters` (
  `ID` mediumint NOT NULL auto_increment,
  `Name` varchar(50) NOT NULL,
  `rColumn` tinyint NOT NULL,
  `uesMode` tinyint NOT NULL,
  `sFind` varchar(255) NOT NULL,
  `sStart` varchar(255) NOT NULL,
  `sEnd` varchar(255) NOT NULL,
  `sReplace` varchar(255) NOT NULL,
  `Flag` tinyint NOT NULL,
  `cotype` tinyint NOT NULL default '0',
  PRIMARY KEY  (`ID`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ;

DROP TABLE IF EXISTS `sea_co_type`;
CREATE TABLE `sea_co_type` (
  `tid` mediumint unsigned NOT NULL auto_increment,
  `cid` mediumint unsigned NOT NULL default '0',
  `tname` varchar(50) NOT NULL default '',
  `siteurl` char(200) NOT NULL default '',
  `getherday` smallint unsigned NOT NULL default '0',
  `playfrom` varchar(50) NOT NULL default '',
  `autocls` enum('0','1') NOT NULL default '0',
  `classid` smallint unsigned NOT NULL default '0',
  `coding` varchar(10) NOT NULL default 'gb2312',
  `sock` enum('0','1') NOT NULL default '0',
  `addtime` int unsigned NOT NULL default '0',
  `cjtime` int unsigned NOT NULL default '0',
  `listconfig` mediumtext,
  `itemconfig` mediumtext,
  `isok` tinyint unsigned NOT NULL default '0',
  `cotype` tinyint NOT NULL default '0',
  PRIMARY KEY  (`tid`),
  KEY `cid` (`cid`,`classid`),
  KEY `addtime` (`addtime`,`cjtime`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_co_url`;
CREATE TABLE `sea_co_url` (
  `uid` mediumint unsigned NOT NULL auto_increment,
  `cid` mediumint unsigned NOT NULL default '0',
  `tid` mediumint unsigned NOT NULL default '0',
  `url` char(255) NOT NULL default '',
  `pic` char(255) NOT NULL default '',
  `succ` enum('0','1') NOT NULL default '0',
  `err` int NOT NULL default '0',
  `cotype` tinyint NOT NULL default '0',
  PRIMARY KEY  (`uid`),
  KEY `cid` (`cid`,`tid`),
  KEY `succ` (`succ`,`err`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_crons`;
CREATE TABLE `sea_crons` (
  `cronid` smallint unsigned NOT NULL auto_increment,
  `available` tinyint NOT NULL default '0',
  `type` enum('user','system') NOT NULL default 'user',
  `name` char(50) NOT NULL default '',
  `filename` char(255) NOT NULL default '',
  `lastrun` int unsigned NOT NULL default '0',
  `nextrun` int unsigned NOT NULL default '0',
  `weekday` tinyint NOT NULL default '0',
  `day` tinyint NOT NULL default '0',
  `hour` tinyint NOT NULL default '0',
  `minute` varchar(255) NOT NULL default '',
  PRIMARY KEY  (`cronid`),
  KEY `nextrun` (`available`,`nextrun`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_data`;
CREATE TABLE `sea_data` (
  `v_id` mediumint unsigned NOT NULL auto_increment,
  `tid` smallint unsigned NOT NULL default '0',
  `v_name` varchar(120) NOT NULL default '',
  `v_state` int unsigned NOT NULL default '0',
  `v_pic` varchar(255) NOT NULL default '',
  `v_spic` varchar(255) NOT NULL default '',
  `v_gpic` varchar(255) NOT NULL default '',
  `v_hit` mediumint unsigned NOT NULL default '0',
  `v_money` smallint NOT NULL default '0',
  `v_vip` varchar(255) NOT NULL default '',
  `v_rank` smallint NOT NULL default '0',
  `v_digg` smallint NOT NULL default '0',
  `v_tread` smallint NOT NULL default '0',
  `v_commend` smallint NOT NULL default '0',
  `v_wrong` smallint unsigned NOT NULL default '0',
  `v_ismake` smallint unsigned NOT NULL default '0',
  `v_actor` varchar(200) default NULL,
  `v_color` varchar(7) NOT NULL default '',
  `v_publishyear` int NULL default '0',
  `v_publisharea` varchar(20) NOT NULL default '',
  `v_addtime` int unsigned NOT NULL default '0',
  `v_topic` mediumint unsigned NOT NULL default '0',
  `v_note` varchar(30) NOT NULL default '',
  `v_tags` varchar(30) NOT NULL default '',
  `v_letter` varchar(3) NOT NULL default '',
  `v_isunion` smallint NOT NULL default '0',
  `v_recycled` smallint NOT NULL default '0',
  `v_director` varchar(200) default NULL,
  `v_enname` varchar(200) default NULL,
  `v_lang` varchar(200) default NULL,
  `v_score` int NULL default '0',
  `v_scorenum` int default '0',
  `v_extratype` mediumtext,
  `v_jq` mediumtext,
  `v_nickname` varchar(60) NULL ,
  `v_reweek` varchar(60) NULL ,
  `v_douban` FLOAT NULL default '0',
  `v_mtime` FLOAT NULL default '0',
  `v_imdb` FLOAT NULL default '0',
  `v_tvs` varchar(60) NULL ,
  `v_company` varchar(60) NULL ,
  `v_dayhit` INT NULL ,
  `v_weekhit` INT NULL ,
  `v_monthhit` INT NULL ,
  `v_daytime` INT NULL ,
  `v_weektime` INT NULL ,
  `v_monthtime` INT NULL ,
  `v_len` VARCHAR(6) NULL ,
  `v_total` VARCHAR(6) NULL ,
  `v_ver` VARCHAR(20) NULL ,
  `v_psd` VARCHAR(30) NULL ,
  `v_longtxt` mediumtext ,
  `v_push` INT NOT NULL DEFAULT '0',
  `v_try` INT NOT NULL DEFAULT '0',
  `v_ai` INT NOT NULL DEFAULT '0',
  PRIMARY KEY  (`v_id`),
  KEY `idx_tid` (`tid`,`v_recycled`,`v_addtime`),
  KEY `idx_addtime` (`v_addtime`),
  KEY `idx_name` (`v_name`,`tid`),
  KEY `idx_rec_dayhit` (`v_recycled`,`v_dayhit`),
  KEY `idx_rec_hit` (`v_recycled`,`v_hit`),
  KEY `idx_rec_score` (`v_recycled`,`v_score`),
  KEY `idx_rec_douban` (`v_recycled`,`v_douban`),
  KEY `idx_tid_dayhit` (`tid`,`v_recycled`,`v_dayhit`),
  KEY `idx_tid_hit` (`tid`,`v_recycled`,`v_hit`),
  KEY `idx_tid_score` (`tid`,`v_recycled`,`v_score`),
  UNIQUE KEY `uniq_enname` (`v_enname`(191))
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_favorite`;
CREATE TABLE sea_favorite(
  `id` int unsigned NOT NULL auto_increment,
  `uid` int NOT NULL default 0,
  `vid` int NOT NULL default 0,
  `kptime` int NOT NULL default 0,
  PRIMARY KEY  (`id`),
  KEY `idx_vid` (`vid`),
  UNIQUE KEY `uk_uid_vid` (`uid`,`vid`),
  KEY `idx_uid_vid` (`uid`,`vid`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_erradd`;
CREATE TABLE `sea_erradd` (
  `id` int unsigned NOT NULL auto_increment,
  `vid` mediumint unsigned NOT NULL,
  `author` char(60) NOT NULL default '',
  `ip` varchar(45) NOT NULL default '',
  `errtxt` longtext,
  `sendtime` int unsigned NOT NULL default '0',
  `ischeck` INT NOT NULL,
  KEY `id` (`id`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_flink`;
CREATE TABLE `sea_flink` (
  `id` smallint unsigned NOT NULL auto_increment,
  `sortrank` smallint NOT NULL default '0',
  `url` char(60) NOT NULL default '',
  `webname` char(30) NOT NULL default '',
  `msg` char(200) NOT NULL default '',
  `email` char(50) NOT NULL default '',
  `logo` char(60) NOT NULL default '',
  `dtime` int unsigned NOT NULL default '0',
  `ischeck` smallint NOT NULL default '1',
  PRIMARY KEY  (`id`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_guestbook`;
CREATE TABLE `sea_guestbook` (
  `id` mediumint unsigned NOT NULL auto_increment,
  `uid` mediumint unsigned NOT NULL default '0',
  `title` varchar(60) NOT NULL default '',
  `mid` mediumint unsigned default '0',
  `posttime` int unsigned NOT NULL default '0',
  `uname` varchar(30) NOT NULL default '',
  `ip` varchar(45) NOT NULL default '',
  `dtime` int unsigned NOT NULL default '0',
  `ischeck` smallint NOT NULL default '1',
  `msg` mediumtext,
  PRIMARY KEY  (`id`),
  KEY `ischeck` (`ischeck`),
  KEY `idx_ischeck_id` (`ischeck`,`id`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_myad`;
CREATE TABLE `sea_myad` (
  `aid` mediumint unsigned NOT NULL auto_increment,
  `adname` varchar(100) NOT NULL default '',
  `adenname` varchar(60) NOT NULL default '',
  `timeset` int unsigned NOT NULL default '0',
  `intro` char(255) NOT NULL default '',
  `adsbody` mediumtext,
  PRIMARY KEY  (`aid`),
  KEY `timeset` (`timeset`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_mytag`;
CREATE TABLE `sea_mytag` (
  `aid` mediumint unsigned NOT NULL auto_increment,
  `tagname` varchar(30) NOT NULL default '',
  `tagdes` varchar(50) NOT NULL default '0',
  `addtime` int unsigned NOT NULL default '0',
  `tagcontent` mediumtext,
  PRIMARY KEY  (`aid`),
  KEY `tagname` (`tagname`,`addtime`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_news`;
CREATE TABLE `sea_news` (
  `n_id` mediumint unsigned NOT NULL auto_increment,
  `tid` smallint unsigned NOT NULL default '0',
  `n_title` char(255) NOT NULL default '',
  `n_pic` char(255) NOT NULL default '',
  `n_spic` char(255) NOT NULL default '',
  `n_gpic` char(255) NOT NULL default '',
  `n_hit` mediumint unsigned NOT NULL default '0',
  `n_money` smallint NOT NULL default '0',
  `n_rank` smallint NOT NULL default '0',
  `n_digg` smallint NOT NULL default '0',
  `n_tread` smallint NOT NULL default '0',
  `n_commend` smallint NOT NULL default '0',
  `n_author` varchar(80) default NULL,
  `n_color` char(7) NOT NULL default '',
  `n_addtime` int unsigned NOT NULL default '0',
  `n_note` smallint NOT NULL default '0',
  `n_letter` char(3) NOT NULL default '',
  `n_isunion` smallint NOT NULL default '0',
  `n_recycled` smallint NOT NULL default '0',
  `n_entitle` varchar(200) default NULL,
  `n_outline` varchar(255) default NULL,
  `n_keyword` varchar(80) default NULL,
  `n_from` varchar(50) default NULL,
  `n_score` bigint default '0',
  `n_scorenum` int default '0',
  `n_content` longtext,
  `n_push` INT NOT NULL DEFAULT '0',
  PRIMARY KEY  (`n_id`),
  KEY `tid` (`n_rank`,`tid`,`n_commend`,`n_hit`),
  KEY `v_addtime` (`n_addtime`,`n_digg`,`n_tread`,`n_isunion`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_playdata`;
CREATE TABLE `sea_playdata` (
  `v_id` mediumint unsigned NOT NULL default '0',
  `tid` smallint unsigned NOT NULL default '0',
  `body` longtext,
  `body1` longtext,
  PRIMARY KEY  (`v_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_search_keywords`;
CREATE TABLE `sea_search_keywords` (
  `aid` mediumint unsigned NOT NULL auto_increment,
  `keyword` char(30) NOT NULL default '',
  `spwords` char(50) NOT NULL default '',
  `count` mediumint unsigned NOT NULL default '1',
  `result` mediumint unsigned NOT NULL default '0',
  `lasttime` int unsigned NOT NULL default '0',
  `tid` smallint unsigned NOT NULL default '0',
  PRIMARY KEY  (`aid`),
  UNIQUE KEY `uk_keyword` (`keyword`),
  KEY `idx_lasttime_count` (`lasttime`,`count`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_tags`;
CREATE TABLE `sea_tags` (
  `tagid` int unsigned NOT NULL auto_increment,
  `tag` char(30) NOT NULL default '',
  `usenum` mediumint unsigned NOT NULL default '0',
  `vids` mediumtext NOT NULL,
  PRIMARY KEY  (`tagid`),
  KEY `usenum` (`usenum`),
  KEY `tag` (`tag`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_temp`;
CREATE TABLE `sea_temp` (
  `v_id` mediumint unsigned NOT NULL auto_increment,
  `tid` smallint unsigned NOT NULL default '0',
  `v_name` varchar(120) NOT NULL default '',
  `v_state` int unsigned NOT NULL default '0',
  `v_pic` varchar(255) NOT NULL default '',
  `v_actor` varchar(200) default NULL,
  `v_publishyear` char(20) NOT NULL default '0',
  `v_publisharea` char(20) NOT NULL default '',
  `v_addtime` int unsigned NOT NULL default '0',
  `v_note` char(30) NOT NULL default '',
  `v_letter` char(3) NOT NULL default '',
  `v_playdata` longtext,
  `v_des` longtext,
  `v_director` varchar(200) default NULL,
  `v_enname` varchar(200) default NULL,
  `v_lang` varchar(200) default NULL,
  PRIMARY KEY  (`v_id`),
  KEY `tid` (`tid`),
  KEY `v_addtime` (`v_addtime`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_topic`;
CREATE TABLE `sea_topic` (
  `id` smallint unsigned NOT NULL auto_increment,
  `name` char(30) NOT NULL default '',
  `enname` char(60) NOT NULL default '',
  `sort` int NOT NULL default '0',
  `template` char(50) NOT NULL default '',
  `pic` char(255) NOT NULL default '',
  `spic` char(255) NOT NULL default '',
  `gpic` char(255) NOT NULL default '',
  `des` mediumtext,
  `vod` mediumtext NOT NULL,
  `news` mediumtext NOT NULL,
  `keyword` mediumtext NULL,
  `content` mediumtext NULL,
  `addtime` INT NOT NULL,
  PRIMARY KEY  (`id`),
  KEY `sort` (`sort`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_type`;
CREATE TABLE `sea_type` (
  `tid` smallint unsigned NOT NULL auto_increment,
  `upid` tinyint unsigned NOT NULL default '0',
  `tname` char(30) NOT NULL default '',
  `tenname` char(60) NOT NULL default '',
  `torder` int NOT NULL default '0',
  `templist` char(50) NOT NULL default '',
  `templist_1` char(50) NOT NULL default '',
  `templist_2` char(50) NOT NULL default '',
  `title` char(50) NOT NULL default '',
  `keyword` char(50) NOT NULL default '',
  `description` char(50) NOT NULL default '',
  `ishidden` smallint NOT NULL default '0',
  `unionid` longtext,
  `tptype` smallint NOT NULL default '0',
  PRIMARY KEY  (`tid`),
  KEY `upid` (`upid`,`ishidden`),
  KEY `torder` (`torder`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_jqtype`;
CREATE TABLE `sea_jqtype` (
  `tid` smallint unsigned NOT NULL auto_increment,
  `upid` smallint NOT NULL default '0',
  `tname` char(30) NOT NULL default '',
  `ishidden` smallint NOT NULL default '0',
  PRIMARY KEY  (`tid`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_member`;
CREATE TABLE `sea_member` (
  `id` mediumint unsigned NOT NULL auto_increment,
  `username` varchar(20) NOT NULL default '',
  `password` varchar(255) NOT NULL default '',
  `email` char(255) NOT NULL default '',
  `phone` varchar(20) DEFAULT NULL,
  `logincount` smallint NOT NULL default '0',
  `regip` varchar(45) NOT NULL default '',
  `regtime` int NOT NULL default '0',
  `gid` smallint NOT NULL,
  `points` int NOT NULL default '0',
  `state` smallint NOT NULL default '1',
  `stime` int NOT NULL default '1533686888',
  `vipendtime` VARCHAR(15) NOT NULL,
  `msgbody` mediumtext NULL,
  `msgstate` VARCHAR(2) NOT NULL,
  `pic` VARCHAR(255) NOT NULL,
  PRIMARY KEY  (`id`),
  UNIQUE KEY `uk_username` (`username`),
  UNIQUE KEY `uk_phone` (`phone`),
  KEY `idx_email` (`email`(191))
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_member_auth_token`;
CREATE TABLE `sea_member_auth_token` (
  `id` bigint unsigned NOT NULL auto_increment,
  `uid` mediumint unsigned NOT NULL default '0',
  `selector` char(24) NOT NULL default '',
  `token_hash` char(64) NOT NULL default '',
  `device_name` varchar(120) NOT NULL default '',
  `created_at` int unsigned NOT NULL default '0',
  `last_used_at` int unsigned NOT NULL default '0',
  `revoked_at` int unsigned default NULL,
  PRIMARY KEY  (`id`),
  UNIQUE KEY `uk_selector` (`selector`),
  KEY `idx_uid` (`uid`),
  KEY `idx_last_used` (`last_used_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_admin_auth_token`;
CREATE TABLE `sea_admin_auth_token` (
  `id` bigint unsigned NOT NULL auto_increment,
  `admin_id` int unsigned NOT NULL default '0',
  `selector` char(24) NOT NULL default '',
  `token_hash` char(64) NOT NULL default '',
  `device_name` varchar(120) NOT NULL default '',
  `created_at` int unsigned NOT NULL default '0',
  `last_used_at` int unsigned NOT NULL default '0',
  `revoked_at` int unsigned default NULL,
  PRIMARY KEY  (`id`),
  UNIQUE KEY `uk_selector` (`selector`),
  KEY `idx_admin_id` (`admin_id`),
  KEY `idx_last_used` (`last_used_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_member_oauth`;
CREATE TABLE `sea_member_oauth` (
  `id` int unsigned NOT NULL auto_increment,
  `uid` mediumint unsigned NOT NULL DEFAULT '0',
  `provider` varchar(20) NOT NULL DEFAULT '',
  `openid` varchar(128) NOT NULL DEFAULT '',
  `unionid` varchar(128) NOT NULL DEFAULT '',
  `nickname` varchar(100) NOT NULL DEFAULT '',
  `avatar` varchar(255) NOT NULL DEFAULT '',
  `email` varchar(255) NOT NULL DEFAULT '',
  `addtime` int unsigned NOT NULL DEFAULT '0',
  `lasttime` int unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY  (`id`),
  UNIQUE KEY `uk_provider_openid` (`provider`,`openid`),
  KEY `idx_uid` (`uid`),
  KEY `idx_unionid` (`provider`,`unionid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_sms_code`;
CREATE TABLE `sea_sms_code` (
  `id` int unsigned NOT NULL auto_increment,
  `scene` varchar(16) NOT NULL default '',
  `channel` varchar(8) NOT NULL default '',
  `target` varchar(64) NOT NULL default '',
  `uid` mediumint unsigned NOT NULL default '0',
  `code` char(6) NOT NULL default '',
  `sendtime` int unsigned NOT NULL default '0',
  `expiretime` int unsigned NOT NULL default '0',
  `attempts` tinyint unsigned NOT NULL default '0',
  `ip` varchar(45) NOT NULL default '',
  PRIMARY KEY  (`id`),
  UNIQUE KEY `uk_scene_channel_target` (`scene`,`channel`,`target`),
  KEY `idx_sendtime` (`sendtime`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_member_group`;
CREATE TABLE `sea_member_group` (
  `gid` int unsigned NOT NULL auto_increment,
  `gname` varchar(32) NOT NULL default '',
  `gtype` mediumtext NOT NULL,
  `g_auth` varchar(32) NOT NULL default '',
  `g_upgrade` int NOT NULL default '0',
  `g_authvalue` int NOT NULL default '0',
  PRIMARY KEY  (`gid`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_buy`;
CREATE TABLE `sea_buy` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `uid` int NOT NULL DEFAULT '0',
  `vid` int NOT NULL DEFAULT '0',
  `vfrom` int NOT NULL DEFAULT '0',
  `vpaypoints` int NOT NULL DEFAULT '0',
  `kptime` int NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_uid_vid_vfrom` (`uid`,`vid`,`vfrom`),
  KEY `idx_uid_kptime` (`uid`,`kptime`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_cck`;
CREATE TABLE `sea_cck` (
  `id` int NOT NULL AUTO_INCREMENT,
  `ckey` varchar(80) NOT NULL,
  `climit` int NOT NULL,
  `maketime` timestamp NULL DEFAULT NULL,
  `usetime` timestamp NULL DEFAULT NULL,
  `uname` varchar(20) DEFAULT NULL,
  `status` varchar(1) NOT NULL,
  `rtype` tinyint unsigned NOT NULL DEFAULT 1,
  `uid` int unsigned NOT NULL DEFAULT 0,
  `paylog_id` bigint unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `id` (`id`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
DROP TABLE IF EXISTS `sea_paylog`;
CREATE TABLE `sea_paylog` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `orderno` varchar(64) NOT NULL DEFAULT '',
  `uid` int unsigned NOT NULL DEFAULT 0,
  `uname` varchar(50) NOT NULL DEFAULT '',
  `rtype` tinyint unsigned NOT NULL DEFAULT 1,
  `channel` varchar(20) NOT NULL DEFAULT '',
  `amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `currency` varchar(10) NOT NULL DEFAULT 'CNY',
  `points` int NOT NULL DEFAULT 0,
  `ratio` decimal(12,4) NOT NULL DEFAULT 0.0000,
  `status` tinyint NOT NULL DEFAULT 0,
  `trade_no` varchar(80) NOT NULL DEFAULT '',
  `card_id` int NOT NULL DEFAULT 0,
  `card_key` varchar(80) NOT NULL DEFAULT '',
  `parent_uid` int unsigned NOT NULL DEFAULT 0,
  `dist_level` tinyint unsigned NOT NULL DEFAULT 0,
  `dist_rate` decimal(6,4) NOT NULL DEFAULT 0.0000,
  `remark` varchar(255) NOT NULL DEFAULT '',
  `ip` varchar(45) NOT NULL DEFAULT '',
  `user_agent` varchar(255) NOT NULL DEFAULT '',
  `ext` text NULL,
  `addtime` int NOT NULL DEFAULT 0,
  `paytime` int NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_orderno` (`orderno`),
  KEY `idx_uid` (`uid`),
  KEY `idx_rtype_status` (`rtype`,`status`),
  KEY `idx_status_addtime` (`status`,`addtime`),
  KEY `idx_channel` (`channel`),
  KEY `idx_parent` (`parent_uid`,`dist_level`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
DROP TABLE IF EXISTS `sea_ie`;
CREATE TABLE `sea_ie` (
  `id` int NOT NULL AUTO_INCREMENT,
  `ip` varchar(45) NOT NULL,
  `addtime` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `id` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
DROP TABLE IF EXISTS `sea_zyk`;
CREATE TABLE `sea_zyk` (
  `zid` int NOT NULL AUTO_INCREMENT,
  `zname` varchar(60) NOT NULL,
  `zapi` varchar(255) NOT NULL,
  `zinfo` varchar(255) NOT NULL default '暂无',
  `ztype` varchar(1) NOT NULL default '1',
  `filter_config` mediumtext,
  `replace_config` mediumtext,
  PRIMARY KEY (`zid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_hyzbuy`;
CREATE TABLE `sea_hyzbuy` (
  `id` int NOT NULL AUTO_INCREMENT,
  `uname` varchar(20) NOT NULL,
  `gid` int NOT NULL,
  `paypoints` int NOT NULL,
  `mon` int NOT NULL,
  `paytime` int NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_uname_paytime` (`uname`,`paytime`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_danmaku_report`;
CREATE TABLE `sea_danmaku_report` (
  `rid` int unsigned NOT NULL AUTO_INCREMENT,
  `cid` int NOT NULL,
  `uid` int unsigned NOT NULL DEFAULT 0,
  `reporter_key` varchar(190) NOT NULL DEFAULT '',
  `reason` varchar(60) NOT NULL DEFAULT '',
  `detail` varchar(255) NOT NULL DEFAULT '',
  `id` varchar(128) NOT NULL DEFAULT '',
  `text` varchar(255) NOT NULL DEFAULT '',
  `type` varchar(128) NOT NULL DEFAULT '',
  `time` varchar(20) NOT NULL DEFAULT '',
  `ip` varchar(64) NOT NULL DEFAULT '',
  `status` tinyint NOT NULL DEFAULT 0,
  `handle_time` int unsigned NOT NULL DEFAULT 0,
  `handle_admin` varchar(60) NOT NULL DEFAULT '',
  PRIMARY KEY (`rid`),
  UNIQUE KEY `uk_cid_reporter` (`cid`,`reporter_key`),
  KEY `id` (`id`),
  KEY `idx_cid` (`cid`),
  KEY `idx_status` (`status`,`rid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_danmaku_ip`;
CREATE TABLE `sea_danmaku_ip` (
  `ip` varchar(64) NOT NULL,
  `c` int NOT NULL DEFAULT '1',
  `time` int NOT NULL DEFAULT 0,
  PRIMARY KEY (`ip`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_danmaku_list`;
CREATE TABLE `sea_danmaku_list` (
  `id` varchar(128) NOT NULL DEFAULT '',
  `vid` int unsigned NOT NULL DEFAULT 0,
  `source_no` int NOT NULL DEFAULT 0,
  `episode_no` int NOT NULL DEFAULT 0,
  `cid` int NOT NULL AUTO_INCREMENT,
  `uid` int unsigned NOT NULL DEFAULT 0,
  `type` varchar(32) NOT NULL DEFAULT 'right',
  `text` varchar(360) NOT NULL,
  `color` varchar(32) NOT NULL DEFAULT '#FFFFFF',
  `size` varchar(32) NOT NULL DEFAULT 'normal',
  `videotime` float NOT NULL DEFAULT 0,
  `ip` varchar(64) NOT NULL DEFAULT '',
  `time` int NOT NULL DEFAULT 0,
  `user` varchar(60) NOT NULL DEFAULT '游客',
  `status` tinyint NOT NULL DEFAULT 1,
  `report_count` int unsigned NOT NULL DEFAULT 0,
  `client_msg_id` varchar(64) DEFAULT NULL,
  `source` varchar(16) NOT NULL DEFAULT 'web',
  `audit_time` int unsigned NOT NULL DEFAULT 0,
  `update_time` int unsigned NOT NULL DEFAULT 0,
  `hidden_reason` varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY (`cid`),
  KEY `id` (`id`),
  KEY `idx_pool_time` (`vid`,`source_no`,`episode_no`,`status`,`videotime`),
  KEY `idx_uid_status` (`uid`,`status`,`time`),
  KEY `idx_status_time` (`status`,`time`),
  KEY `idx_report_count` (`report_count`,`status`),
  UNIQUE KEY `uk_uid_client_msg` (`uid`,`client_msg_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_danmaku_mute`;
CREATE TABLE `sea_danmaku_mute` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `uid` int unsigned NOT NULL DEFAULT 0,
  `username` varchar(60) NOT NULL DEFAULT '',
  `actor_key` varchar(190) NOT NULL DEFAULT '',
  `scope` varchar(20) NOT NULL DEFAULT 'all',
  `until` int unsigned NOT NULL DEFAULT 0,
  `reason` varchar(255) NOT NULL DEFAULT '',
  `admin_name` varchar(60) NOT NULL DEFAULT '',
  `addtime` int unsigned NOT NULL DEFAULT 0,
  `updatetime` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_uid_until` (`uid`,`until`),
  KEY `idx_actor` (`actor_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_danmaku_send_state`;
CREATE TABLE `sea_danmaku_send_state` (
  `actor_key` varchar(190) NOT NULL,
  `last_send` int unsigned NOT NULL DEFAULT 0,
  `window_start` int unsigned NOT NULL DEFAULT 0,
  `window_count` int unsigned NOT NULL DEFAULT 0,
  `update_time` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`actor_key`),
  KEY `idx_update` (`update_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_danmaku_event`;
CREATE TABLE `sea_danmaku_event` (
  `event_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `cid` int NOT NULL DEFAULT 0,
  `pool_key` varchar(190) NOT NULL DEFAULT '',
  `action` varchar(16) NOT NULL DEFAULT 'upsert',
  `addtime` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`event_id`),
  KEY `idx_pool_event` (`pool_key`(189),`event_id`),
  KEY `idx_addtime` (`addtime`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_danmaku_preference`;
CREATE TABLE `sea_danmaku_preference` (
  `uid` int unsigned NOT NULL,
  `settings_json` text,
  `settings_revision` int unsigned NOT NULL DEFAULT 0,
  `settings_update_time` bigint NOT NULL DEFAULT 0,
  `updatetime` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`uid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_dist_user`;
CREATE TABLE `sea_dist_user` (
  `uid` int unsigned NOT NULL,
  `invite_code` varchar(16) DEFAULT NULL,
  `status` tinyint unsigned NOT NULL DEFAULT 0,
  `grade` tinyint unsigned NOT NULL DEFAULT 1,
  `apply_time` int unsigned NOT NULL DEFAULT 0,
  `audit_time` int unsigned NOT NULL DEFAULT 0,
  `audit_admin` varchar(32) NOT NULL DEFAULT '',
  `audit_remark` varchar(255) NOT NULL DEFAULT '',
  `last_active_time` int unsigned NOT NULL DEFAULT 0,
  `create_time` int unsigned NOT NULL DEFAULT 0,
  `update_time` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`uid`),
  UNIQUE KEY `uk_invite_code` (`invite_code`),
  KEY `idx_status` (`status`),
  KEY `idx_grade` (`grade`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_dist_relation`;
CREATE TABLE `sea_dist_relation` (
  `uid` int unsigned NOT NULL,
  `parent_uid` int unsigned NOT NULL DEFAULT 0,
  `p1_uid` int unsigned NOT NULL DEFAULT 0,
  `p2_uid` int unsigned NOT NULL DEFAULT 0,
  `p3_uid` int unsigned NOT NULL DEFAULT 0,
  `depth` smallint unsigned NOT NULL DEFAULT 0,
  `path` varchar(255) NOT NULL DEFAULT '',
  `bind_type` tinyint unsigned NOT NULL DEFAULT 0,
  `bind_source` varchar(20) NOT NULL DEFAULT '',
  `bind_ref` varchar(64) NOT NULL DEFAULT '',
  `status` tinyint unsigned NOT NULL DEFAULT 1,
  `bind_time` int unsigned NOT NULL DEFAULT 0,
  `update_time` int unsigned NOT NULL DEFAULT 0,
  `close_reason` varchar(100) NOT NULL DEFAULT '',
  PRIMARY KEY (`uid`),
  KEY `idx_parent` (`parent_uid`),
  KEY `idx_p1` (`p1_uid`),
  KEY `idx_p2` (`p2_uid`),
  KEY `idx_p3` (`p3_uid`),
  KEY `idx_path` (`path`(191))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_dist_order`;
CREATE TABLE `sea_dist_order` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `orderno` varchar(64) NOT NULL,
  `buyer_uid` int unsigned NOT NULL DEFAULT 0,
  `trade_type` tinyint unsigned NOT NULL DEFAULT 5,
  `base_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `currency` varchar(10) NOT NULL DEFAULT 'CNY',
  `chain_snapshot` longtext NULL,
  `rule_id` int unsigned NOT NULL DEFAULT 0,
  `rule_version` int unsigned NOT NULL DEFAULT 0,
  `status` tinyint unsigned NOT NULL DEFAULT 0,
  `refund_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `pay_time` int unsigned NOT NULL DEFAULT 0,
  `settle_time` int unsigned NOT NULL DEFAULT 0,
  `create_time` int unsigned NOT NULL DEFAULT 0,
  `update_time` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_orderno` (`orderno`),
  KEY `idx_buyer` (`buyer_uid`),
  KEY `idx_status_settle` (`status`,`settle_time`),
  KEY `idx_paytime` (`pay_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_dist_commission`;
CREATE TABLE `sea_dist_commission` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `order_no` varchar(64) NOT NULL,
  `buyer_uid` int unsigned NOT NULL DEFAULT 0,
  `uid` int unsigned NOT NULL DEFAULT 0,
  `level` tinyint unsigned NOT NULL DEFAULT 1,
  `base_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `rate` decimal(6,4) NOT NULL DEFAULT 0.0000,
  `amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `status` tinyint unsigned NOT NULL DEFAULT 0,
  `settle_time` int unsigned NOT NULL DEFAULT 0,
  `create_time` int unsigned NOT NULL DEFAULT 0,
  `update_time` int unsigned NOT NULL DEFAULT 0,
  `remark` varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_order_uid` (`order_no`,`uid`),
  KEY `idx_uid_status` (`uid`,`status`,`create_time`),
  KEY `idx_status_settle` (`status`,`settle_time`),
  KEY `idx_buyer` (`buyer_uid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_dist_account`;
CREATE TABLE `sea_dist_account` (
  `uid` int unsigned NOT NULL,
  `total_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `pending_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `available_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `frozen_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `withdrawn_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `negative_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `points_converted` decimal(12,2) NOT NULL DEFAULT 0.00,
  `version` int unsigned NOT NULL DEFAULT 0,
  `update_time` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`uid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_dist_withdraw`;
CREATE TABLE `sea_dist_withdraw` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `withdraw_no` varchar(32) NOT NULL,
  `uid` int unsigned NOT NULL DEFAULT 0,
  `amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `fee` decimal(12,2) NOT NULL DEFAULT 0.00,
  `real_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `channel` varchar(20) NOT NULL DEFAULT 'manual',
  `account_info` varchar(512) NOT NULL DEFAULT '',
  `status` tinyint unsigned NOT NULL DEFAULT 0,
  `audit_admin` varchar(32) NOT NULL DEFAULT '',
  `audit_time` int unsigned NOT NULL DEFAULT 0,
  `audit_remark` varchar(255) NOT NULL DEFAULT '',
  `pay_admin` varchar(32) NOT NULL DEFAULT '',
  `pay_time` int unsigned NOT NULL DEFAULT 0,
  `pay_trade_no` varchar(80) NOT NULL DEFAULT '',
  `voucher` varchar(255) NOT NULL DEFAULT '',
  `ip` varchar(45) NOT NULL DEFAULT '',
  `create_time` int unsigned NOT NULL DEFAULT 0,
  `update_time` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_withdraw_no` (`withdraw_no`),
  KEY `idx_uid_status` (`uid`,`status`),
  KEY `idx_status_time` (`status`,`create_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_dist_rule`;
CREATE TABLE `sea_dist_rule` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `scope_type` tinyint unsigned NOT NULL DEFAULT 1,
  `scope_id` int unsigned NOT NULL DEFAULT 0,
  `rate1` decimal(6,4) NOT NULL DEFAULT 0.0000,
  `rate2` decimal(6,4) NOT NULL DEFAULT 0.0000,
  `rate3` decimal(6,4) NOT NULL DEFAULT 0.0000,
  `grade_factor` decimal(6,4) NOT NULL DEFAULT 1.0000,
  `status` tinyint unsigned NOT NULL DEFAULT 0,
  `version` int unsigned NOT NULL DEFAULT 1,
  `effective_time` int unsigned NOT NULL DEFAULT 0,
  `expire_time` int unsigned NOT NULL DEFAULT 0,
  `admin_id` int unsigned NOT NULL DEFAULT 0,
  `create_time` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_scope` (`scope_type`,`scope_id`,`status`),
  KEY `idx_effective` (`effective_time`,`expire_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_dist_log`;
CREATE TABLE `sea_dist_log` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `uid` int unsigned NOT NULL DEFAULT 0,
  `action` varchar(32) NOT NULL DEFAULT '',
  `target_type` varchar(20) NOT NULL DEFAULT '',
  `target_id` varchar(64) NOT NULL DEFAULT '',
  `before_data` longtext NULL,
  `after_data` longtext NULL,
  `operator_type` tinyint unsigned NOT NULL DEFAULT 3,
  `operator_id` int unsigned NOT NULL DEFAULT 0,
  `ip` varchar(45) NOT NULL DEFAULT '',
  `user_agent` varchar(255) NOT NULL DEFAULT '',
  `request_id` varchar(64) NOT NULL DEFAULT '',
  `remark` varchar(255) NOT NULL DEFAULT '',
  `create_time` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_uid_time` (`uid`,`create_time`),
  KEY `idx_action_time` (`action`,`create_time`),
  KEY `idx_target` (`target_type`,`target_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_dist_daily`;
CREATE TABLE `sea_dist_daily` (
  `stat_date` date NOT NULL,
  `uid` int unsigned NOT NULL DEFAULT 0,
  `team_l1` int unsigned NOT NULL DEFAULT 0,
  `team_l2` int unsigned NOT NULL DEFAULT 0,
  `team_l3` int unsigned NOT NULL DEFAULT 0,
  `order_count` int unsigned NOT NULL DEFAULT 0,
  `gmv` decimal(14,2) NOT NULL DEFAULT 0.00,
  `commission_amount` decimal(14,2) NOT NULL DEFAULT 0.00,
  `refund_amount` decimal(14,2) NOT NULL DEFAULT 0.00,
  `active_users` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`stat_date`,`uid`),
  KEY `idx_uid_date` (`uid`,`stat_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_dist_promo`;
CREATE TABLE `sea_dist_promo` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `uid` int unsigned NOT NULL DEFAULT 0,
  `promo_code` varchar(32) NOT NULL,
  `channel` varchar(20) NOT NULL DEFAULT 'other',
  `material_id` int unsigned NOT NULL DEFAULT 0,
  `pv` int unsigned NOT NULL DEFAULT 0,
  `uv` int unsigned NOT NULL DEFAULT 0,
  `reg_count` int unsigned NOT NULL DEFAULT 0,
  `first_order_count` int unsigned NOT NULL DEFAULT 0,
  `pay_amount` decimal(14,2) NOT NULL DEFAULT 0.00,
  `create_time` int unsigned NOT NULL DEFAULT 0,
  `update_time` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_promo_code` (`promo_code`),
  KEY `idx_uid_time` (`uid`,`create_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_credits`;
CREATE TABLE `sea_credits` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL DEFAULT '',
  `uniqname` varchar(100) NOT NULL DEFAULT '',
  `ename` varchar(80) NOT NULL DEFAULT '',
  `type` tinyint NOT NULL DEFAULT '1',
  `sex` tinyint NOT NULL DEFAULT '0',
  `area` varchar(30) NOT NULL DEFAULT '',
  `birthday` varchar(20) NOT NULL DEFAULT '',
  `pic` varchar(255) NOT NULL DEFAULT '',
  `intro` text,
  `ischeck` tinyint NOT NULL DEFAULT '1',
  `addtime` int NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_uniqname_type` (`uniqname`,`type`),
  KEY `idx_type` (`type`),
  KEY `idx_ischeck` (`ischeck`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_v_episode`;
CREATE TABLE `sea_v_episode` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `v_id` mediumint unsigned NOT NULL DEFAULT '0',
  `e_num` smallint unsigned NOT NULL DEFAULT '0',
  `e_title` varchar(120) NOT NULL DEFAULT '',
  `e_plot` mediumtext,
  `e_sort` int NOT NULL DEFAULT '0',
  `e_state` tinyint NOT NULL DEFAULT '1',
  `addtime` int unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_vid_num` (`v_id`,`e_num`),
  KEY `idx_vid_sort` (`v_id`,`e_state`,`e_sort`,`e_num`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_v_role`;
CREATE TABLE `sea_v_role` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `v_id` mediumint unsigned NOT NULL DEFAULT '0',
  `r_name` varchar(80) NOT NULL DEFAULT '',
  `r_intro` text,
  `r_sort` int NOT NULL DEFAULT '0',
  `addtime` int unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_vid_name` (`v_id`,`r_name`),
  KEY `idx_vid_sort` (`v_id`,`r_sort`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_v_cast`;
CREATE TABLE `sea_v_cast` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `v_id` mediumint unsigned NOT NULL DEFAULT '0',
  `c_id` int unsigned NOT NULL DEFAULT '0',
  `role_id` int unsigned NOT NULL DEFAULT '0',
  `role_name` varchar(80) NOT NULL DEFAULT '',
  `cast_type` tinyint NOT NULL DEFAULT '1',
  `cast_sort` int NOT NULL DEFAULT '0',
  `addtime` int unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_vid_credit_role` (`v_id`,`c_id`,`role_id`),
  KEY `idx_vid_sort` (`v_id`,`cast_type`,`cast_sort`),
  KEY `idx_role` (`role_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_ai_censor`;
CREATE TABLE `sea_ai_censor` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `src` varchar(20) NOT NULL DEFAULT '',
  `rid` int unsigned NOT NULL DEFAULT 0,
  `v_id` int unsigned NOT NULL DEFAULT 0,
  `stype` varchar(20) NOT NULL DEFAULT '',
  `title` varchar(255) NOT NULL DEFAULT '',
  `content` text,
  `bad` tinyint NOT NULL DEFAULT 0,
  `category` varchar(30) NOT NULL DEFAULT '',
  `level` tinyint NOT NULL DEFAULT 0,
  `ip` varchar(64) NOT NULL DEFAULT '',
  `addtime` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_src_rid` (`src`,`rid`),
  KEY `idx_bad` (`bad`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_ai_credits_fill`;
CREATE TABLE `sea_ai_credits_fill` (
  `cid` int unsigned NOT NULL,
  `addtime` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`cid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_search_slow_log`;
CREATE TABLE `sea_search_slow_log` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `channel` varchar(32) NOT NULL DEFAULT '',
  `keyword` varchar(255) NOT NULL DEFAULT '',
  `filter_summary` varchar(500) NOT NULL DEFAULT '',
  `engine` varchar(20) NOT NULL DEFAULT 'meili',
  `processing_ms` int unsigned NOT NULL DEFAULT 0,
  `total_ms` int unsigned NOT NULL DEFAULT 0,
  `result_count` int unsigned NOT NULL DEFAULT 0,
  `is_fallback` tinyint NOT NULL DEFAULT 0,
  `is_circuit_open` tinyint NOT NULL DEFAULT 0,
  `created_at` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_created` (`created_at`),
  KEY `idx_channel_created` (`channel`,`created_at`),
  KEY `idx_engine_created` (`engine`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_search_sync_queue`;
CREATE TABLE `sea_search_sync_queue` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `doc_type` varchar(20) NOT NULL DEFAULT '',
  `doc_id` varchar(64) NOT NULL DEFAULT '',
  `action` varchar(10) NOT NULL DEFAULT 'upsert',
  `status` tinyint NOT NULL DEFAULT 0,
  `retries` int unsigned NOT NULL DEFAULT 0,
  `created_at` int unsigned NOT NULL DEFAULT 0,
  `updated_at` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_doc` (`doc_type`,`doc_id`),
  KEY `idx_status_updated` (`status`,`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_api_nonce`;
CREATE TABLE `sea_api_nonce` (
  `nonce_hash` char(64) NOT NULL DEFAULT '',
  `expire_at` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`nonce_hash`),
  KEY `idx_expire` (`expire_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_ai_censor_nonce`;
CREATE TABLE `sea_ai_censor_nonce` (
  `nonce` char(16) NOT NULL DEFAULT '',
  `expire_at` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`nonce`),
  KEY `idx_expire` (`expire_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_score_dedup`;
CREATE TABLE `sea_score_dedup` (
  `kind` varchar(20) NOT NULL DEFAULT '',
  `target_id` int unsigned NOT NULL DEFAULT 0,
  `actor_hash` char(64) NOT NULL DEFAULT '',
  `expire_at` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`kind`,`target_id`,`actor_hash`),
  KEY `idx_expire` (`expire_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_rate_hit`;
CREATE TABLE `sea_rate_hit` (
  `bucket_hash` char(64) NOT NULL DEFAULT '',
  `hit_count` int unsigned NOT NULL DEFAULT 0,
  `window_start` int unsigned NOT NULL DEFAULT 0,
  `expire_at` int unsigned NOT NULL DEFAULT 0,
  `updated_at` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`bucket_hash`),
  KEY `idx_expire` (`expire_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_login_fail`;
CREATE TABLE `sea_login_fail` (
  `key_hash` char(64) NOT NULL DEFAULT '',
  `scope` varchar(16) NOT NULL DEFAULT 'member',
  `fail_count` int unsigned NOT NULL DEFAULT 0,
  `expire_at` int unsigned NOT NULL DEFAULT 0,
  `updated_at` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`key_hash`),
  KEY `idx_expire` (`expire_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_ai_usage`;
CREATE TABLE `sea_ai_usage` (
  `usage_type` varchar(10) NOT NULL DEFAULT '',
  `period_key` varchar(20) NOT NULL DEFAULT '',
  `usage_count` int unsigned NOT NULL DEFAULT 0,
  `updated_at` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`usage_type`,`period_key`),
  KEY `idx_updated` (`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_ai_stat`;
CREATE TABLE `sea_ai_stat` (
  `stat_date` date NOT NULL,
  `scene` varchar(30) NOT NULL DEFAULT '',
  `model` varchar(64) NOT NULL DEFAULT '',
  `calls` int unsigned NOT NULL DEFAULT 0,
  `success` int unsigned NOT NULL DEFAULT 0,
  `fail` int unsigned NOT NULL DEFAULT 0,
  `prompt_tokens` bigint unsigned NOT NULL DEFAULT 0,
  `completion_tokens` bigint unsigned NOT NULL DEFAULT 0,
  `total_tokens` bigint unsigned NOT NULL DEFAULT 0,
  `cache_tokens` bigint unsigned NOT NULL DEFAULT 0,
  `duration_ms` bigint unsigned NOT NULL DEFAULT 0,
  `updated_at` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`stat_date`,`scene`,`model`),
  KEY `idx_model` (`model`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_ai_rotate`;
CREATE TABLE `sea_ai_rotate` (
  `scope` varchar(30) NOT NULL DEFAULT 'default',
  `next_index` int unsigned NOT NULL DEFAULT 0,
  `updated_at` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`scope`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_dedup_fp`;
CREATE TABLE `sea_dedup_fp` (
  `v_id` int unsigned NOT NULL,
  `title_norm` varchar(255) NOT NULL DEFAULT '',
  `title_hash` char(32) NOT NULL DEFAULT '',
  `title_year_hash` char(32) NOT NULL DEFAULT '',
  `year` smallint NOT NULL DEFAULT 0,
  `area` varchar(20) NOT NULL DEFAULT '',
  `tid` smallint unsigned NOT NULL DEFAULT 0,
  `content_hash` char(32) NOT NULL DEFAULT '',
  `content_simhash` char(16) NOT NULL DEFAULT '',
  `url_set_hash` char(32) NOT NULL DEFAULT '',
  `url_count` smallint unsigned NOT NULL DEFAULT 0,
  `has_down` tinyint unsigned NOT NULL DEFAULT 0,
  `complete_score` tinyint unsigned NOT NULL DEFAULT 0,
  `source_ver` int unsigned NOT NULL DEFAULT 0,
  `updated_at` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`v_id`),
  KEY `idx_title` (`title_hash`),
  KEY `idx_title_year` (`title_year_hash`),
  KEY `idx_content` (`content_hash`),
  KEY `idx_sim` (`content_simhash`),
  KEY `idx_urlset` (`url_set_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_dedup_key`;
CREATE TABLE `sea_dedup_key` (
  `v_id` int unsigned NOT NULL,
  `key_type` tinyint unsigned NOT NULL,
  `key_hash` char(32) NOT NULL,
  `extra` varchar(64) NOT NULL DEFAULT '',
  PRIMARY KEY (`key_type`,`key_hash`,`v_id`),
  KEY `idx_vid` (`v_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_dedup_task`;
CREATE TABLE `sea_dedup_task` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `mode` varchar(10) NOT NULL DEFAULT 'content',
  `scope_json` text,
  `status` varchar(12) NOT NULL DEFAULT 'pending',
  `stage` varchar(12) NOT NULL DEFAULT 'fp',
  `cursor` int unsigned NOT NULL DEFAULT 0,
  `pair_cursor` bigint unsigned NOT NULL DEFAULT 0,
  `total_docs` int unsigned NOT NULL DEFAULT 0,
  `processed_docs` int unsigned NOT NULL DEFAULT 0,
  `pair_total` int unsigned NOT NULL DEFAULT 0,
  `pair_judged` int unsigned NOT NULL DEFAULT 0,
  `stats_json` text,
  `admin_id` varchar(30) NOT NULL DEFAULT '',
  `created_at` int unsigned NOT NULL DEFAULT 0,
  `updated_at` int unsigned NOT NULL DEFAULT 0,
  `finished_at` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_status` (`status`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_dedup_pair`;
CREATE TABLE `sea_dedup_pair` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `task_id` int unsigned NOT NULL,
  `a_id` int unsigned NOT NULL,
  `b_id` int unsigned NOT NULL,
  `score` decimal(5,2) NOT NULL DEFAULT 0,
  `level` tinyint unsigned NOT NULL DEFAULT 0,
  `match_json` text,
  `ai_verdict` varchar(16) NOT NULL DEFAULT '',
  `ai_confidence` decimal(5,2) NOT NULL DEFAULT 0,
  `ai_reason` varchar(255) NOT NULL DEFAULT '',
  `ai_master_id` int unsigned NOT NULL DEFAULT 0,
  `ai_merge_advice` varchar(20) NOT NULL DEFAULT '',
  `ai_model` varchar(64) NOT NULL DEFAULT '',
  `ai_time` int unsigned NOT NULL DEFAULT 0,
  `status` tinyint unsigned NOT NULL DEFAULT 0,
  `created_at` int unsigned NOT NULL DEFAULT 0,
  `updated_at` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_pair` (`task_id`,`a_id`,`b_id`),
  KEY `idx_task_level` (`task_id`,`level`,`status`),
  KEY `idx_ids` (`a_id`,`b_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_dedup_cluster`;
CREATE TABLE `sea_dedup_cluster` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `task_id` int unsigned NOT NULL,
  `cluster_key` char(32) NOT NULL,
  `member_ids` text NOT NULL,
  `master_id` int unsigned NOT NULL DEFAULT 0,
  `level` tinyint unsigned NOT NULL DEFAULT 1,
  `score` decimal(5,2) NOT NULL DEFAULT 0,
  `match_json` text,
  `ai_verdict` varchar(16) NOT NULL DEFAULT '',
  `ai_confidence` decimal(5,2) NOT NULL DEFAULT 0,
  `ai_reason` varchar(255) NOT NULL DEFAULT '',
  `ai_master_id` int unsigned NOT NULL DEFAULT 0,
  `status` tinyint unsigned NOT NULL DEFAULT 0,
  `handled_by` varchar(30) NOT NULL DEFAULT '',
  `handled_at` int unsigned NOT NULL DEFAULT 0,
  `created_at` int unsigned NOT NULL DEFAULT 0,
  `updated_at` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_cluster` (`task_id`,`cluster_key`),
  KEY `idx_task_status` (`task_id`,`level`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_dedup_ai_cache`;
CREATE TABLE `sea_dedup_ai_cache` (
  `cache_key` char(40) NOT NULL,
  `a_id` int unsigned NOT NULL,
  `b_id` int unsigned NOT NULL,
  `verdict` varchar(16) NOT NULL,
  `confidence` decimal(5,2) NOT NULL DEFAULT 0,
  `reason` varchar(255) NOT NULL DEFAULT '',
  `canonical_title` varchar(120) NOT NULL DEFAULT '',
  `master_id` int unsigned NOT NULL DEFAULT 0,
  `merge_advice` varchar(20) NOT NULL DEFAULT '',
  `model` varchar(64) NOT NULL DEFAULT '',
  `raw_json` text,
  `created_at` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`cache_key`),
  KEY `idx_pair` (`a_id`,`b_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_dedup_ignore`;
CREATE TABLE `sea_dedup_ignore` (
  `a_id` int unsigned NOT NULL,
  `b_id` int unsigned NOT NULL,
  `admin_id` varchar(30) NOT NULL DEFAULT '',
  `created_at` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`a_id`,`b_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_dedup_trash`;
CREATE TABLE `sea_dedup_trash` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `log_id` bigint unsigned NOT NULL DEFAULT 0,
  `v_id` int unsigned NOT NULL,
  `title` varchar(255) NOT NULL DEFAULT '',
  `snapshot_json` longtext NOT NULL,
  `created_at` int unsigned NOT NULL DEFAULT 0,
  `restored_at` int unsigned NOT NULL DEFAULT 0,
  `purge_after` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_vid` (`v_id`),
  KEY `idx_purge` (`restored_at`,`purge_after`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sea_dedup_log`;
CREATE TABLE `sea_dedup_log` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `task_id` int unsigned NOT NULL DEFAULT 0,
  `cluster_id` bigint unsigned NOT NULL DEFAULT 0,
  `action` varchar(16) NOT NULL,
  `master_id` int unsigned NOT NULL DEFAULT 0,
  `target_ids` text NOT NULL,
  `detail_json` text,
  `admin_id` varchar(30) NOT NULL DEFAULT '',
  `created_at` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_task` (`task_id`),
  KEY `idx_time` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

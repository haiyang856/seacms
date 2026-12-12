DROP TABLE IF EXISTS `sea_admin`;
CREATE TABLE `sea_admin` (
  `id` mediumint(8) unsigned NOT NULL auto_increment,
  `name` varchar(20) NOT NULL default '',
  `password` varchar(255) NOT NULL default '',
  `logincount` smallint(6) NOT NULL default '0',
  `loginip` varchar(16) NOT NULL default '',
  `logintime` int(10) NOT NULL default '0',
  `groupid` smallint(4) NOT NULL,
  `state` smallint(4) NOT NULL default '1',
  PRIMARY KEY  (`id`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `sea_arcrank`;
CREATE TABLE `sea_arcrank` (
  `id` smallint(5) unsigned NOT NULL auto_increment,
  `rank` smallint(6) NOT NULL default '0',
  `membername` char(20) NOT NULL default '',
  `adminrank` smallint(6) NOT NULL default '0',
  `money` smallint(8) unsigned NOT NULL default '500',
  `scores` mediumint(8) NOT NULL default '0',
  `purviews` longtext,
  PRIMARY KEY  (`id`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `sea_comment`;
CREATE TABLE `sea_comment` (
  `id` int(10) unsigned NOT NULL auto_increment,
  `uid` mediumint(8) unsigned NOT NULL default '0',
  `v_id` mediumint(8) unsigned NOT NULL default '0',
  `typeid` smallint(5) unsigned NOT NULL default '0',
  `username` char(20) NOT NULL default '',
  `ip` char(15) NOT NULL default '',
  `ischeck` smallint(6) NOT NULL default '0',
  `dtime` int(10) unsigned NOT NULL default '0',
  `msg` mediumtext,
  `m_type` int(6) unsigned NOT NULL default '0',
  `reply` int(6) unsigned NOT NULL default '0',
  `agree` int(6) unsigned NOT NULL default '0',
  `anti` int(6) unsigned NOT NULL default '0',
  `pic` char(255) NOT NULL default '',
  `vote` int(6) unsigned NOT NULL default '0',
  PRIMARY KEY  (`id`),
  KEY `v_id` (`v_id`,`ischeck`),
  KEY `idx_vid_check_id` (`v_id`,`ischeck`,`id`),
  KEY `idx_ip_id` (`ip`,`id`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `sea_content`;
CREATE TABLE `sea_content` (
  `v_id` mediumint(8) NOT NULL default '0',
  `tid` smallint(8) unsigned NOT NULL default '0',
  `body` longtext,
  PRIMARY KEY  (`v_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `sea_count`;
CREATE TABLE `sea_count` (
  `id` int(11) NOT NULL auto_increment,
  `userip` varchar(16) default NULL,
  `serverurl` varchar(255) default NULL,
  `updatetime` varchar(50) default NULL,
  PRIMARY KEY  (`id`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `sea_co_cls`;
CREATE TABLE `sea_co_cls` (
  `id` mediumint(8) unsigned NOT NULL auto_increment,
  `clsname` varchar(50) NOT NULL default '',
  `sysclsid` smallint(5) unsigned NOT NULL default '0',
  `cotype` tinyint(4) NOT NULL default '0',  
  PRIMARY KEY  (`id`),
  KEY `sysclsid` (`sysclsid`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `sea_co_config`;
CREATE TABLE `sea_co_config` (
  `cid` mediumint(8) unsigned NOT NULL auto_increment,
  `cname` varchar(50) NOT NULL default '',
  `getlistnum` int(10) NOT NULL default '0',
  `getconnum` int(10) NOT NULL default '0',
  `cotype` tinyint(4) NOT NULL default '0',
  PRIMARY KEY  (`cid`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `sea_co_data`;
CREATE TABLE `sea_co_data` (
  `v_id` mediumint(8) unsigned NOT NULL auto_increment,
  `tid` smallint(8) unsigned NOT NULL default '0',
  `tname` char(60) NOT NULL default '',
  `v_name` char(60) NOT NULL default '',
  `v_state` int(10) unsigned NOT NULL default '0',
  `v_pic` char(255) NOT NULL default '',
  `v_spic` char(255) NOT NULL default '',
  `v_gpic` char(255) NOT NULL default '',
  `v_hit` mediumint(8) unsigned NOT NULL default '0',
  `v_money` smallint(6) NOT NULL default '0',
  `v_rank` smallint(6) NOT NULL default '0',
  `v_digg` smallint(6) NOT NULL default '0',
  `v_tread` smallint(6) NOT NULL default '0',
  `v_commend` smallint(6) NOT NULL default '0',
  `v_wrong` smallint(8) unsigned NOT NULL default '0',
  `v_director` varchar(200) NOT NULL default '',
  `v_enname` varchar(200) NOT NULL default '',
  `v_lang` varchar(200) NOT NULL default '',
  `v_actor` varchar(200) NOT NULL default '',
  `v_color` char(7) NOT NULL default '',
  `v_publishyear` char(20) NOT NULL default '0',
  `v_publisharea` char(20) NOT NULL default '',
  `v_addtime` int(10) unsigned NOT NULL default '0',
  `v_topic` mediumint(8) unsigned NOT NULL default '0',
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `sea_co_news`;
CREATE TABLE `sea_co_news` (
  `n_id` mediumint(8) unsigned NOT NULL auto_increment,
  `tid` smallint(8) unsigned NOT NULL default '0',
  `n_title` char(60) NOT NULL default '',
  `n_keyword` varchar(80) default NULL,
  `n_pic` char(255) NOT NULL default '',
  `n_hit` mediumint(8) unsigned NOT NULL default '0',
  `n_author` varchar(80) default NULL,
  `n_addtime` int(10) NOT NULL default '0',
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
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci ;

DROP TABLE IF EXISTS `sea_co_filters`;
CREATE TABLE `sea_co_filters` (
  `ID` mediumint(8) NOT NULL auto_increment,
  `Name` varchar(50) NOT NULL,
  `rColumn` tinyint(1) NOT NULL,
  `uesMode` tinyint(1) NOT NULL,
  `sFind` varchar(255) NOT NULL,
  `sStart` varchar(255) NOT NULL,
  `sEnd` varchar(255) NOT NULL,
  `sReplace` varchar(255) NOT NULL,
  `Flag` tinyint(1) NOT NULL,
  `cotype` tinyint(4) NOT NULL default '0',
  PRIMARY KEY  (`ID`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci ;

DROP TABLE IF EXISTS `sea_co_type`;
CREATE TABLE `sea_co_type` (
  `tid` mediumint(8) unsigned NOT NULL auto_increment,
  `cid` smallint(5) unsigned NOT NULL default '0',
  `tname` varchar(50) NOT NULL default '',
  `siteurl` char(200) NOT NULL default '',
  `getherday` smallint(5) unsigned NOT NULL default '0',
  `playfrom` varchar(50) NOT NULL default '',
  `autocls` enum('0','1') NOT NULL default '0',
  `classid` smallint(5) unsigned NOT NULL default '0',
  `coding` varchar(10) NOT NULL default 'gb2312',
  `sock` enum('0','1') NOT NULL default '0',
  `addtime` int(10) unsigned NOT NULL default '0',
  `cjtime` int(10) unsigned NOT NULL default '0',
  `listconfig` mediumtext,
  `itemconfig` mediumtext,
  `isok` tinyint(1) unsigned NOT NULL default '0',
  `cotype` tinyint(4) NOT NULL default '0',
  PRIMARY KEY  (`tid`),
  KEY `cid` (`cid`,`classid`),
  KEY `addtime` (`addtime`,`cjtime`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `sea_co_url`;
CREATE TABLE `sea_co_url` (
  `uid` mediumint(8) unsigned NOT NULL auto_increment,
  `cid` smallint(5) unsigned NOT NULL default '0',
  `tid` smallint(5) unsigned NOT NULL default '0',
  `url` char(255) NOT NULL default '',
  `pic` char(255) NOT NULL default '',
  `succ` enum('0','1') NOT NULL default '0',
  `err` int(5) NOT NULL default '0',
  `cotype` tinyint(4) NOT NULL default '0',
  PRIMARY KEY  (`uid`),
  KEY `cid` (`cid`,`tid`),
  KEY `succ` (`succ`,`err`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `sea_crons`;
CREATE TABLE `sea_crons` (
  `cronid` smallint(6) unsigned NOT NULL auto_increment,
  `available` tinyint(1) NOT NULL default '0',
  `type` enum('user','system') NOT NULL default 'user',
  `name` char(50) NOT NULL default '',
  `filename` char(255) NOT NULL default '',
  `lastrun` int(10) unsigned NOT NULL default '0',
  `nextrun` int(10) unsigned NOT NULL default '0',
  `weekday` tinyint(1) NOT NULL default '0',
  `day` tinyint(2) NOT NULL default '0',
  `hour` tinyint(2) NOT NULL default '0',
  `minute` char(36) NOT NULL default '',
  PRIMARY KEY  (`cronid`),
  KEY `nextrun` (`available`,`nextrun`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `sea_data`;
CREATE TABLE `sea_data` (
  `v_id` mediumint(8) unsigned NOT NULL auto_increment,
  `tid` smallint(8) unsigned NOT NULL default '0',
  `v_name` varchar(120) NOT NULL default '',
  `v_state` int(10) unsigned NOT NULL default '0',
  `v_pic` varchar(255) NOT NULL default '',
  `v_spic` varchar(255) NOT NULL default '',
  `v_gpic` varchar(255) NOT NULL default '',
  `v_hit` mediumint(8) unsigned NOT NULL default '0',
  `v_money` smallint(6) NOT NULL default '0',
  `v_vip` varchar(255) NOT NULL default '',
  `v_rank` smallint(6) NOT NULL default '0',
  `v_digg` smallint(6) NOT NULL default '0',
  `v_tread` smallint(6) NOT NULL default '0',
  `v_commend` smallint(6) NOT NULL default '0',
  `v_wrong` smallint(8) unsigned NOT NULL default '0',
  `v_ismake` smallint(1) unsigned NOT NULL default '0',
  `v_actor` varchar(200) default NULL,
  `v_color` varchar(7) NOT NULL default '',
  `v_publishyear` int(10) NULL default '0',
  `v_publisharea` varchar(20) NOT NULL default '',
  `v_addtime` int(10) unsigned NOT NULL default '0',
  `v_topic` mediumint(8) unsigned NOT NULL default '0',
  `v_note` varchar(30) NOT NULL default '',
  `v_tags` varchar(30) NOT NULL default '',
  `v_letter` varchar(3) NOT NULL default '',
  `v_isunion` smallint(6) NOT NULL default '0',
  `v_recycled` smallint(6) NOT NULL default '0',
  `v_director` varchar(200) default NULL,
  `v_enname` varchar(200) default NULL,
  `v_lang` varchar(200) default NULL,
  `v_score` int(10) NULL default '0',
  `v_scorenum` int(10) default '1',
  `v_extratype` mediumtext,
  `v_jq` mediumtext,
  `v_nickname` varchar(60) NULL ,
  `v_reweek` varchar(60) NULL ,
  `v_douban` FLOAT NULL default '0',
  `v_mtime` FLOAT NULL default '0',
  `v_imdb` FLOAT NULL default '0',
  `v_tvs` varchar(60) NULL ,
  `v_company` varchar(60) NULL ,
  `v_dayhit` INT( 10 ) NULL ,
  `v_weekhit` INT( 10 ) NULL ,
  `v_monthhit` INT( 10 ) NULL ,
  `v_daytime` INT( 10 ) NULL ,
  `v_weektime` INT( 10 ) NULL ,
  `v_monthtime` INT( 10 ) NULL ,
  `v_len` VARCHAR( 6 ) NULL ,
  `v_total` VARCHAR( 6 ) NULL ,
  `v_ver` VARCHAR( 20 ) NULL ,
  `v_psd` VARCHAR( 30 ) NULL ,
  `v_longtxt` mediumtext ,
  `v_push` INT(1) NOT NULL DEFAULT '0',
  `v_try` INT(5) NOT NULL DEFAULT '0',
  `v_ai` INT(1) NOT NULL DEFAULT '0',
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
  KEY `idx_tid_score` (`tid`,`v_recycled`,`v_score`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `sea_favorite`;
CREATE TABLE sea_favorite(
  `id` int(11) unsigned NOT NULL auto_increment,
  `uid` int(11) NOT NULL default 0,
  `vid` int(11) NOT NULL default 0,
  `kptime` int(10) NOT NULL default 0,
  PRIMARY KEY  (`id`),
  KEY `idx_vid` (`vid`),
  KEY `idx_uid_vid` (`uid`,`vid`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `sea_erradd`;
CREATE TABLE `sea_erradd` (
  `id` int(10) unsigned NOT NULL auto_increment,
  `vid` mediumint(8) unsigned NOT NULL,
  `author` char(60) NOT NULL default '',
  `ip` char(15) NOT NULL default '',
  `errtxt` longtext,
  `sendtime` int(10) unsigned NOT NULL default '0',
  `ischeck` INT(1) NOT NULL,
  KEY `id` (`id`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `sea_flink`;
CREATE TABLE `sea_flink` (
  `id` smallint(5) unsigned NOT NULL auto_increment,
  `sortrank` smallint(6) NOT NULL default '0',
  `url` char(60) NOT NULL default '',
  `webname` char(30) NOT NULL default '',
  `msg` char(200) NOT NULL default '',
  `email` char(50) NOT NULL default '',
  `logo` char(60) NOT NULL default '',
  `dtime` int(10) unsigned NOT NULL default '0',
  `ischeck` smallint(6) NOT NULL default '1',
  PRIMARY KEY  (`id`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `sea_guestbook`;
CREATE TABLE `sea_guestbook` (
  `id` mediumint(8) unsigned NOT NULL auto_increment,
  `uid` mediumint(8) unsigned NOT NULL default '0',
  `title` varchar(60) NOT NULL default '',
  `mid` mediumint(8) unsigned default '0',
  `posttime` int(10) unsigned NOT NULL default '0',
  `uname` varchar(30) NOT NULL default '',
  `ip` varchar(20) NOT NULL default '',
  `dtime` int(10) unsigned NOT NULL default '0',
  `ischeck` smallint(6) NOT NULL default '1',
  `msg` mediumtext,
  PRIMARY KEY  (`id`),
  KEY `ischeck` (`ischeck`),
  KEY `idx_ischeck_id` (`ischeck`,`id`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `sea_myad`;
CREATE TABLE `sea_myad` (
  `aid` mediumint(8) unsigned NOT NULL auto_increment,
  `adname` varchar(100) NOT NULL default '',
  `adenname` varchar(60) NOT NULL default '',
  `timeset` int(10) unsigned NOT NULL default '0',
  `intro` char(255) NOT NULL default '',
  `adsbody` mediumtext,
  PRIMARY KEY  (`aid`),
  KEY `timeset` (`timeset`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `sea_mytag`;
CREATE TABLE `sea_mytag` (
  `aid` mediumint(8) unsigned NOT NULL auto_increment,
  `tagname` varchar(30) NOT NULL default '',
  `tagdes` varchar(50) NOT NULL default '0',
  `addtime` int(10) unsigned NOT NULL default '0',
  `tagcontent` mediumtext,
  PRIMARY KEY  (`aid`),
  KEY `tagname` (`tagname`,`addtime`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `sea_news`;
CREATE TABLE `sea_news` (
  `n_id` mediumint(8) unsigned NOT NULL auto_increment,
  `tid` smallint(8) unsigned NOT NULL default '0',
  `n_title` char(255) NOT NULL default '',
  `n_pic` char(255) NOT NULL default '',
  `n_spic` char(255) NOT NULL default '',
  `n_gpic` char(255) NOT NULL default '',
  `n_hit` mediumint(8) unsigned NOT NULL default '0',
  `n_money` smallint(6) NOT NULL default '0',
  `n_rank` smallint(6) NOT NULL default '0',
  `n_digg` smallint(6) NOT NULL default '0',
  `n_tread` smallint(6) NOT NULL default '0',
  `n_commend` smallint(6) NOT NULL default '0',
  `n_author` varchar(80) default NULL,
  `n_color` char(7) NOT NULL default '',
  `n_addtime` int(10) unsigned NOT NULL default '0',
  `n_note` smallint(6) NOT NULL default '0',
  `n_letter` char(3) NOT NULL default '',
  `n_isunion` smallint(6) NOT NULL default '0',
  `n_recycled` smallint(6) NOT NULL default '0',
  `n_entitle` varchar(200) default NULL,
  `n_outline` varchar(255) default NULL,
  `n_keyword` varchar(80) default NULL,
  `n_from` varchar(50) default NULL,
  `n_score` bigint(10) default '0',
  `n_scorenum` int(10) default '0',
  `n_content` longtext,
  `n_push` INT(1) NOT NULL DEFAULT '0',
  PRIMARY KEY  (`n_id`),
  KEY `tid` (`n_rank`,`tid`,`n_commend`,`n_hit`),
  KEY `v_addtime` (`n_addtime`,`n_digg`,`n_tread`,`n_isunion`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `sea_playdata`;
CREATE TABLE `sea_playdata` (
  `v_id` mediumint(8) NOT NULL default '0',
  `tid` smallint(8) unsigned NOT NULL default '0',
  `body` longtext,
  `body1` longtext,
  PRIMARY KEY  (`v_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `sea_search_keywords`;
CREATE TABLE `sea_search_keywords` (
  `aid` mediumint(8) unsigned NOT NULL auto_increment,
  `keyword` char(30) NOT NULL default '',
  `spwords` char(50) NOT NULL default '',
  `count` mediumint(8) unsigned NOT NULL default '1',
  `result` mediumint(8) unsigned NOT NULL default '0',
  `lasttime` int(10) unsigned NOT NULL default '0',
  `tid` smallint(5) unsigned NOT NULL default '0',
  PRIMARY KEY  (`aid`),
  UNIQUE KEY `uk_keyword` (`keyword`),
  KEY `idx_lasttime_count` (`lasttime`,`count`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `sea_tags`;
CREATE TABLE `sea_tags` (
  `tagid` int(11) unsigned NOT NULL auto_increment,
  `tag` char(30) NOT NULL default '',
  `usenum` mediumint(6) unsigned NOT NULL default '0',
  `vids` mediumtext NOT NULL,
  PRIMARY KEY  (`tagid`),
  KEY `usenum` (`usenum`),
  KEY `tag` (`tag`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `sea_temp`;
CREATE TABLE `sea_temp` (
  `v_id` mediumint(8) unsigned NOT NULL auto_increment,
  `tid` smallint(8) unsigned NOT NULL default '0',
  `v_name` char(60) NOT NULL default '',
  `v_state` int(10) unsigned NOT NULL default '0',
  `v_pic` char(100) NOT NULL default '',
  `v_actor` varchar(200) default NULL,
  `v_publishyear` char(20) NOT NULL default '0',
  `v_publisharea` char(20) NOT NULL default '',
  `v_addtime` int(10) unsigned NOT NULL default '0',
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
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `sea_topic`;
CREATE TABLE `sea_topic` (
  `id` smallint(6) unsigned NOT NULL auto_increment,
  `name` char(30) NOT NULL default '',
  `enname` char(60) NOT NULL default '',
  `sort` int(11) NOT NULL default '0',
  `template` char(50) NOT NULL default '',
  `pic` char(255) NOT NULL default '',
  `spic` char(255) NOT NULL default '',
  `gpic` char(255) NOT NULL default '',
  `des` mediumtext,
  `vod` mediumtext NOT NULL,
  `news` mediumtext NOT NULL,
  `keyword` mediumtext NULL,
  `content` mediumtext NULL,
  `addtime` INT(10) NOT NULL,
  PRIMARY KEY  (`id`),
  KEY `sort` (`sort`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `sea_type`;
CREATE TABLE `sea_type` (
  `tid` smallint(6) unsigned NOT NULL auto_increment,
  `upid` tinyint(6) unsigned NOT NULL default '0',
  `tname` char(30) NOT NULL default '',
  `tenname` char(60) NOT NULL default '',
  `torder` int(11) NOT NULL default '0',
  `templist` char(50) NOT NULL default '',
  `templist_1` char(50) NOT NULL default '',
  `templist_2` char(50) NOT NULL default '',
  `title` char(50) NOT NULL default '',
  `keyword` char(50) NOT NULL default '',
  `description` char(50) NOT NULL default '',
  `ishidden` smallint(6) NOT NULL default '0',
  `unionid` longtext,
  `tptype` smallint(1) NOT NULL default '0',
  PRIMARY KEY  (`tid`),
  KEY `upid` (`upid`,`ishidden`),
  KEY `torder` (`torder`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `sea_jqtype`;
CREATE TABLE `sea_jqtype` (
  `tid` smallint(6) unsigned NOT NULL auto_increment,
  `upid` smallint(6) NOT NULL default '0',
  `tname` char(30) NOT NULL default '',
  `ishidden` smallint(6) NOT NULL default '0',
  PRIMARY KEY  (`tid`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `sea_member`;
CREATE TABLE `sea_member` (
  `id` mediumint(8) unsigned NOT NULL auto_increment,
  `username` varchar(20) NOT NULL default '',
  `password` varchar(255) NOT NULL default '',
  `email` char(255) NOT NULL default '',
  `phone` varchar(20) DEFAULT NULL,
  `logincount` smallint(6) NOT NULL default '0',
  `regip` varchar(16) NOT NULL default '',
  `regtime` int(10) NOT NULL default '0',
  `gid` smallint(4) NOT NULL,
  `points` int(10) NOT NULL default '0', 
  `state` smallint(4) NOT NULL default '1',
  `stime` int(10) NOT NULL default '1533686888', 
  `vipendtime` VARCHAR(15) NOT NULL, 
  `msgbody` mediumtext NULL, 
  `msgstate` VARCHAR(2) NOT NULL,
  `pic` VARCHAR(255) NOT NULL,
  PRIMARY KEY  (`id`),
  UNIQUE KEY `uk_username` (`username`),
  UNIQUE KEY `uk_phone` (`phone`),
  KEY `idx_email` (`email`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `sea_member_oauth`;
CREATE TABLE `sea_member_oauth` (
  `id` int(10) unsigned NOT NULL auto_increment,
  `uid` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `provider` varchar(20) NOT NULL DEFAULT '',
  `openid` varchar(128) NOT NULL DEFAULT '',
  `unionid` varchar(128) NOT NULL DEFAULT '',
  `nickname` varchar(100) NOT NULL DEFAULT '',
  `avatar` varchar(255) NOT NULL DEFAULT '',
  `email` varchar(255) NOT NULL DEFAULT '',
  `addtime` int(10) unsigned NOT NULL DEFAULT '0',
  `lasttime` int(10) unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY  (`id`),
  UNIQUE KEY `uk_provider_openid` (`provider`,`openid`),
  KEY `idx_uid` (`uid`),
  KEY `idx_unionid` (`provider`,`unionid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `sea_sms_code`;
CREATE TABLE `sea_sms_code` (
  `id` int(10) unsigned NOT NULL auto_increment,
  `scene` varchar(16) NOT NULL default '',
  `channel` varchar(8) NOT NULL default '',
  `target` varchar(64) NOT NULL default '',
  `uid` mediumint(8) unsigned NOT NULL default '0',
  `code` char(6) NOT NULL default '',
  `sendtime` int(10) unsigned NOT NULL default '0',
  `expiretime` int(10) unsigned NOT NULL default '0',
  `attempts` tinyint(3) unsigned NOT NULL default '0',
  `ip` varchar(16) NOT NULL default '',
  PRIMARY KEY  (`id`),
  UNIQUE KEY `uk_scene_channel_target` (`scene`,`channel`,`target`),
  KEY `idx_sendtime` (`sendtime`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `sea_member_group`;
CREATE TABLE `sea_member_group` (
  `gid` int(11) unsigned NOT NULL auto_increment,
  `gname` varchar(32) NOT NULL default '',
  `gtype` mediumtext NOT NULL,
  `g_auth` varchar(32) NOT NULL default '',
  `g_upgrade` int(11) NOT NULL default '0',
  `g_authvalue` int(11) NOT NULL default '0',
  PRIMARY KEY  (`gid`)
) ENGINE=InnoDB  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `sea_buy`;
CREATE TABLE IF NOT EXISTS `sea_buy` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `uid` int(11) NOT NULL DEFAULT '0',
  `vid` int(11) NOT NULL DEFAULT '0',
  `vfrom` int(11) NOT NULL DEFAULT '0',
  `vpaypoints` int(10) NOT NULL DEFAULT '0',
  `kptime` int(10) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `sea_cck`;
CREATE TABLE IF NOT EXISTS `sea_cck` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `ckey` varchar(80) NOT NULL,
  `climit` int(11) NOT NULL,
  `maketime` timestamp NULL DEFAULT NULL,
  `usetime` timestamp NULL DEFAULT NULL,
  `uname` varchar(20) DEFAULT NULL,
  `status` varchar(1) NOT NULL,
  `rtype` tinyint unsigned NOT NULL DEFAULT 1 COMMENT '充值类型：1充值卡 2在线充值 3分销提成 4签到 5推广链接 6注册赠送',
  `uid` int unsigned NOT NULL DEFAULT 0 COMMENT '使用会员ID',
  `paylog_id` bigint unsigned NOT NULL DEFAULT 0 COMMENT '统一充值记录ID',
  PRIMARY KEY (`id`),
  KEY `id` (`id`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
DROP TABLE IF EXISTS `sea_paylog`;
CREATE TABLE IF NOT EXISTS `sea_paylog` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `orderno` varchar(64) NOT NULL DEFAULT '' COMMENT '商户订单号',
  `uid` int unsigned NOT NULL DEFAULT 0 COMMENT '会员ID',
  `uname` varchar(50) NOT NULL DEFAULT '' COMMENT '会员用户名',
  `rtype` tinyint unsigned NOT NULL DEFAULT 1 COMMENT '1充值卡充值 2在线充值 3分销提成',
  `channel` varchar(20) NOT NULL DEFAULT '' COMMENT 'card/alipay/wechat/mazfu/usdt',
  `amount` decimal(12,2) NOT NULL DEFAULT 0.00 COMMENT '支付金额或卡面值',
  `currency` varchar(10) NOT NULL DEFAULT 'CNY' COMMENT 'CNY/USDT/POINTS',
  `points` int NOT NULL DEFAULT 0 COMMENT '到账积分',
  `ratio` decimal(12,4) NOT NULL DEFAULT 0.0000 COMMENT '兑换比例快照',
  `status` tinyint NOT NULL DEFAULT 0 COMMENT '0待支付 1已支付 2已关闭 3失败',
  `trade_no` varchar(80) NOT NULL DEFAULT '' COMMENT '第三方交易号',
  `card_id` int NOT NULL DEFAULT 0 COMMENT '充值卡记录ID',
  `card_key` varchar(80) NOT NULL DEFAULT '' COMMENT '充值卡号',
  `parent_uid` int unsigned NOT NULL DEFAULT 0 COMMENT '上级会员ID（三级分销预留）',
  `dist_level` tinyint unsigned NOT NULL DEFAULT 0 COMMENT '分销层级1/2/3（预留）',
  `dist_rate` decimal(6,4) NOT NULL DEFAULT 0.0000 COMMENT '分销比例（预留）',
  `remark` varchar(255) NOT NULL DEFAULT '' COMMENT '备注',
  `ip` varchar(45) NOT NULL DEFAULT '' COMMENT '下单IP',
  `user_agent` varchar(255) NOT NULL DEFAULT '' COMMENT '客户端标识',
  `ext` text NULL COMMENT '扩展数据JSON',
  `addtime` int NOT NULL DEFAULT 0 COMMENT '下单时间',
  `paytime` int NOT NULL DEFAULT 0 COMMENT '支付/到账时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_orderno` (`orderno`),
  KEY `idx_uid` (`uid`),
  KEY `idx_rtype_status` (`rtype`,`status`),
  KEY `idx_status_addtime` (`status`,`addtime`),
  KEY `idx_channel` (`channel`),
  KEY `idx_parent` (`parent_uid`,`dist_level`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
DROP TABLE IF EXISTS `sea_ie`;
CREATE TABLE IF NOT EXISTS `sea_ie` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `ip` varchar(15) NOT NULL,
  `addtime` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `id` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
DROP TABLE IF EXISTS `sea_zyk`;
CREATE TABLE IF NOT EXISTS `sea_zyk` (
  `zid` int(6) NOT NULL AUTO_INCREMENT,
  `zname` varchar(60) NOT NULL,
  `zapi` varchar(255) NOT NULL,
  `zinfo` varchar(255) NOT NULL default '暂无',
  `ztype` varchar(1) NOT NULL default '1',
  `filter_config` mediumtext COMMENT '过滤配置(JSON格式)',
  `replace_config` mediumtext COMMENT '替换配置(JSON格式)',
  PRIMARY KEY (`zid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `sea_hyzbuy`;
CREATE TABLE IF NOT EXISTS `sea_hyzbuy` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `uname` varchar(20) NOT NULL,
  `gid` int(6) NOT NULL,
  `paypoints` int(10) NOT NULL,
  `mon` int(6) NOT NULL,
  `paytime` int(10) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `sea_danmaku_report`;
CREATE TABLE IF NOT EXISTS `sea_danmaku_report` (
  `rid` int unsigned NOT NULL AUTO_INCREMENT,
  `cid` int(12) NOT NULL COMMENT '弹幕ID',
  `uid` int unsigned NOT NULL DEFAULT 0,
  `reporter_key` varchar(190) NOT NULL,
  `reason` varchar(60) NOT NULL,
  `detail` varchar(255) NOT NULL,
  `id` varchar(128) NOT NULL COMMENT '弹幕池id',
  `text` varchar(255) NOT NULL COMMENT '举报内容',
  `type` varchar(128) NOT NULL COMMENT '举报类型',
  `time` varchar(20) NOT NULL COMMENT '举报时间',
  `ip` varchar(64) NOT NULL COMMENT '举报者IP',
  `status` tinyint NOT NULL DEFAULT 0,
  `handle_time` int unsigned NOT NULL DEFAULT 0,
  `handle_admin` varchar(60) NOT NULL,
  PRIMARY KEY (`rid`),
  UNIQUE KEY `uk_cid_reporter` (`cid`,`reporter_key`),
  KEY `id` (`id`),
  KEY `idx_cid` (`cid`),
  KEY `idx_status` (`status`,`rid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `sea_danmaku_ip`;
CREATE TABLE IF NOT EXISTS `sea_danmaku_ip` (
  `ip` varchar(64) NOT NULL COMMENT '发送弹幕的IP地址',
  `c` int(5) NOT NULL DEFAULT '1' COMMENT '规定时间内的发送次数',
  `time` int(10) NOT NULL,
  PRIMARY KEY (`ip`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `sea_danmaku_list`;
CREATE TABLE IF NOT EXISTS `sea_danmaku_list` (
  `id` varchar(128) NOT NULL COMMENT '弹幕池id',
  `vid` int unsigned NOT NULL DEFAULT 0,
  `source_no` int NOT NULL DEFAULT 0,
  `episode_no` int NOT NULL DEFAULT 0,
  `cid` int(12) NOT NULL AUTO_INCREMENT COMMENT '弹幕id',
  `uid` int unsigned NOT NULL DEFAULT 0,
  `type` varchar(32) NOT NULL COMMENT '弹幕类型',
  `text` varchar(128) NOT NULL COMMENT '弹幕内容',
  `color` varchar(32) NOT NULL COMMENT '弹幕颜色',
  `size` varchar(32) NOT NULL COMMENT '弹幕大小',
  `videotime` float NOT NULL COMMENT '时间点',
  `ip` varchar(64) NOT NULL COMMENT '用户ip',
  `time` int(10) NOT NULL COMMENT '发送时间',
  `user` varchar(60) NOT NULL COMMENT '用户名',
  `status` tinyint NOT NULL DEFAULT 1 COMMENT '0待审1通过2驳回3举报隐藏',
  `report_count` int unsigned NOT NULL DEFAULT 0,
  `client_msg_id` varchar(64) DEFAULT NULL,
  `source` varchar(16) NOT NULL DEFAULT 'web',
  `audit_time` int unsigned NOT NULL DEFAULT 0,
  `update_time` int unsigned NOT NULL DEFAULT 0,
  `hidden_reason` varchar(255) NOT NULL,
  PRIMARY KEY (`cid`),
  KEY `id` (`id`),
  KEY `idx_pool_time` (`vid`,`source_no`,`episode_no`,`status`,`videotime`),
  KEY `idx_uid_status` (`uid`,`status`,`time`),
  KEY `idx_status_time` (`status`,`time`),
  KEY `idx_report_count` (`report_count`,`status`),
  UNIQUE KEY `uk_uid_client_msg` (`uid`,`client_msg_id`)
) ENGINE=InnoDB AUTO_INCREMENT=0 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `sea_danmaku_mute` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `uid` int unsigned NOT NULL DEFAULT 0,
  `username` varchar(60) NOT NULL,
  `actor_key` varchar(190) NOT NULL,
  `scope` varchar(20) NOT NULL DEFAULT 'all',
  `until` int unsigned NOT NULL DEFAULT 0,
  `reason` varchar(255) NOT NULL,
  `admin_name` varchar(60) NOT NULL,
  `addtime` int unsigned NOT NULL DEFAULT 0,
  `updatetime` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_uid_until` (`uid`,`until`),
  KEY `idx_actor` (`actor_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `sea_danmaku_send_state` (
  `actor_key` varchar(190) NOT NULL,
  `last_send` int unsigned NOT NULL DEFAULT 0,
  `window_start` int unsigned NOT NULL DEFAULT 0,
  `window_count` int unsigned NOT NULL DEFAULT 0,
  `update_time` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`actor_key`),
  KEY `idx_update` (`update_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `sea_danmaku_event` (
  `event_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `cid` int NOT NULL DEFAULT 0,
  `pool_key` varchar(190) NOT NULL,
  `action` varchar(16) NOT NULL DEFAULT 'upsert',
  `addtime` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`event_id`),
  KEY `idx_pool_event` (`pool_key`,`event_id`),
  KEY `idx_addtime` (`addtime`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `sea_danmaku_preference` (
  `uid` int unsigned NOT NULL,
  `settings_json` text,
  `blocked_words_json` text,
  `blocked_users_json` text,
  `settings_revision` int unsigned NOT NULL DEFAULT 0,
  `settings_update_time` bigint NOT NULL DEFAULT 0,
  `blocks_revision` int unsigned NOT NULL DEFAULT 0,
  `blocks_update_time` bigint NOT NULL DEFAULT 0,
  `updatetime` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`uid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `sea_player_ad_log` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `event_uuid` varchar(64) NOT NULL,
  `ad_id` varchar(40) NOT NULL,
  `vid` int unsigned NOT NULL DEFAULT 0,
  `terminal` varchar(16) NOT NULL DEFAULT 'web',
  `event_type` varchar(20) NOT NULL DEFAULT 'impression',
  `actor_key` varchar(190) NOT NULL,
  `episode_key` varchar(190) NOT NULL,
  `addtime` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_event_uuid` (`event_uuid`),
  KEY `idx_freq` (`actor_key`,`ad_id`,`addtime`),
  KEY `idx_episode` (`actor_key`,`ad_id`,`episode_key`,`addtime`),
  KEY `idx_addtime` (`addtime`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `sea_player_ad_stat_daily` (
  `stat_date` date NOT NULL,
  `ad_id` varchar(40) NOT NULL,
  `terminal` varchar(16) NOT NULL DEFAULT '',
  `impressions` int unsigned NOT NULL DEFAULT 0,
  `completes` int unsigned NOT NULL DEFAULT 0,
  `skips` int unsigned NOT NULL DEFAULT 0,
  `clicks` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`stat_date`,`ad_id`,`terminal`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- 三级分销数据表（v1.2）
-- 存量库升级：若 sea_paylog 缺少 parent_uid/dist_level/dist_rate，请执行：
-- ALTER TABLE `sea_paylog` ADD COLUMN `parent_uid` int unsigned NOT NULL DEFAULT 0 COMMENT '上级会员ID（三级分销）' AFTER `card_key`, ADD COLUMN `dist_level` tinyint unsigned NOT NULL DEFAULT 0 COMMENT '分销层级1/2/3' AFTER `parent_uid`, ADD COLUMN `dist_rate` decimal(6,4) NOT NULL DEFAULT 0.0000 COMMENT '分销比例' AFTER `dist_level`, ADD INDEX `idx_parent` (`parent_uid`,`dist_level`);

CREATE TABLE IF NOT EXISTS `sea_dist_user` (
  `uid` int unsigned NOT NULL COMMENT '会员ID',
  `invite_code` varchar(16) DEFAULT NULL COMMENT '邀请码',
  `status` tinyint unsigned NOT NULL DEFAULT 0 COMMENT '0待审核 1正常 2冻结 3已拒绝 4清退 5注销',
  `grade` tinyint unsigned NOT NULL DEFAULT 1 COMMENT '1普通 2铜牌 3银牌 4金牌',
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='分销员身份表';

CREATE TABLE IF NOT EXISTS `sea_dist_relation` (
  `uid` int unsigned NOT NULL COMMENT '会员ID',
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
  KEY `idx_path` (`path`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='分销关系表';

CREATE TABLE IF NOT EXISTS `sea_dist_order` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `orderno` varchar(64) NOT NULL,
  `buyer_uid` int unsigned NOT NULL DEFAULT 0,
  `trade_type` tinyint unsigned NOT NULL DEFAULT 5,
  `base_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `currency` varchar(10) NOT NULL DEFAULT 'CNY',
  `chain_snapshot` json DEFAULT NULL,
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='分销订单快照表';

CREATE TABLE IF NOT EXISTS `sea_dist_commission` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='佣金流水表';

CREATE TABLE IF NOT EXISTS `sea_dist_account` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='分销账户表';

CREATE TABLE IF NOT EXISTS `sea_dist_withdraw` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='分销提现申请表';

CREATE TABLE IF NOT EXISTS `sea_dist_rule` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='分佣规则版本表';

CREATE TABLE IF NOT EXISTS `sea_dist_log` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `uid` int unsigned NOT NULL DEFAULT 0,
  `action` varchar(32) NOT NULL DEFAULT '',
  `target_type` varchar(20) NOT NULL DEFAULT '',
  `target_id` varchar(64) NOT NULL DEFAULT '',
  `before_data` json DEFAULT NULL,
  `after_data` json DEFAULT NULL,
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='分销审计日志表';

CREATE TABLE IF NOT EXISTS `sea_dist_daily` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='分销日统计汇总表';

CREATE TABLE IF NOT EXISTS `sea_dist_promo` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='推广渠道统计表';

CREATE TABLE IF NOT EXISTS `sea_credits` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='演职人员资料表';

CREATE TABLE IF NOT EXISTS `sea_v_episode` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `v_id` mediumint(8) unsigned NOT NULL DEFAULT '0' COMMENT '影片ID，对应 sea_data.v_id',
  `e_num` smallint(6) unsigned NOT NULL DEFAULT '0' COMMENT '集数，从1开始',
  `e_title` varchar(120) NOT NULL DEFAULT '' COMMENT '分集标题',
  `e_plot` mediumtext COMMENT '分集剧情，纯文本，换行分段',
  `e_sort` int(10) NOT NULL DEFAULT '0' COMMENT '排序',
  `e_state` tinyint(1) NOT NULL DEFAULT '1' COMMENT '1显示 0隐藏',
  `addtime` int(10) unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_vid_num` (`v_id`,`e_num`),
  KEY `idx_vid_sort` (`v_id`,`e_state`,`e_sort`,`e_num`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='影片分集剧情';

CREATE TABLE IF NOT EXISTS `sea_v_role` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `v_id` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `r_name` varchar(80) NOT NULL DEFAULT '' COMMENT '角色名',
  `r_intro` text COMMENT '角色介绍，纯文本',
  `r_sort` int(10) NOT NULL DEFAULT '0',
  `addtime` int(10) unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_vid_name` (`v_id`,`r_name`),
  KEY `idx_vid_sort` (`v_id`,`r_sort`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='影片角色';

CREATE TABLE IF NOT EXISTS `sea_v_cast` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `v_id` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `c_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '演职人员ID sea_credits.id',
  `role_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '关联角色 sea_v_role.id，0=无',
  `role_name` varchar(80) NOT NULL DEFAULT '' COMMENT '角色名快照',
  `cast_type` tinyint(3) NOT NULL DEFAULT '1' COMMENT '1演员 2导演',
  `cast_sort` int(10) NOT NULL DEFAULT '0',
  `addtime` int(10) unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_vid_credit_role` (`v_id`,`c_id`,`role_id`),
  KEY `idx_vid_sort` (`v_id`,`cast_type`,`cast_sort`),
  KEY `idx_role` (`role_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='影片演员/演职人员关联';

CREATE TABLE IF NOT EXISTS `sea_ai_censor` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `src` varchar(20) NOT NULL DEFAULT '' COMMENT '来源 guestbook/comment/danmaku/erradd',
  `rid` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '来源记录ID',
  `v_id` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '关联视频/新闻ID',
  `stype` varchar(20) NOT NULL DEFAULT '' COMMENT '来源细分（留言/视频评论/新闻评论/弹幕/报错）',
  `title` varchar(255) NOT NULL DEFAULT '' COMMENT '关联内容标题',
  `content` text COMMENT '审查内容原文',
  `bad` tinyint(4) NOT NULL DEFAULT 0 COMMENT '1=违规',
  `category` varchar(30) NOT NULL DEFAULT '' COMMENT '违规类别',
  `level` tinyint(4) NOT NULL DEFAULT 0 COMMENT '严重程度 1-3',
  `ip` varchar(64) NOT NULL DEFAULT '' COMMENT '来源IP',
  `addtime` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '检测时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_src_rid` (`src`,`rid`),
  KEY `idx_bad` (`bad`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='AI内容合规审查记录';

CREATE TABLE IF NOT EXISTS `sea_ai_credits_fill` (
  `cid` int(10) unsigned NOT NULL COMMENT '演职人员ID',
  `addtime` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '处理时间',
  PRIMARY KEY (`cid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='演职人员AI填充记录';

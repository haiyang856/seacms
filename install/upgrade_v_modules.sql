-- 分集剧情 / 角色 / 演员表模块 存量库升级脚本
-- 仅需执行一次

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

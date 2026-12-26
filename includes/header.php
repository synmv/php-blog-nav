<?php
/**
 * 兼容层：旧代码若 include 本文件，转由主题模板输出。
 * 新代码请直接使用 theme_view('layout', $vars)。
 */
require_once __DIR__ . '/theme.php';
theme_view('header', ['view' => 'header']);

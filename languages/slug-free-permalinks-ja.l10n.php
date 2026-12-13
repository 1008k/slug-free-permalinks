<?php

if (! defined('ABSPATH')) {
    exit;
}

return array(
    'x-generator' => 'slug-free-permalinks',
    'translation-revision-date' => '2026-12-08 00:00+0000',
    'plural-forms' => 'nplurals=1; plural=0;',
    'project-id-version' => 'Slug-Free Permalinks 2.0.0',
    'language' => 'ja',
    'messages' => array(
        'Slug-Free Permalinks' => 'Slug-Free Permalinks',
        'Extend WordPress permalink settings with IDs, slugs and custom fields for posts, custom post types and taxonomies.' => 'WordPress標準のパーマリンク設定を拡張し、通常投稿・カスタム投稿タイプ・タクソノミーのURLにID、スラッグ、カスタムフィールドを利用できます。',
        '%s (Post type name, for example post.)' => '%s（投稿タイプ名。例: post）',
        '%s (Value of the custom field configured below.)' => '%s（下記で設定したカスタムフィールドの値）',
        'Could not save permalink settings.' => 'パーマリンク設定を保存できませんでした。',
        'Settings' => '設定',
        'Enter a valid permalink structure with a fixed prefix and one or more distinct identifier tags.' => '固定の接頭辞と重複しない識別子タグを1つ以上含む有効なパーマリンク構造を入力してください。',
        'Enter a valid custom field name for each selected custom field identifier.' => 'カスタムフィールドを識別子として使う場合は、有効なフィールド名を入力してください。',
        'Two content types use conflicting permalink structures.' => '2つのコンテンツタイプのパーマリンク構造が競合しています。',
        'Regular posts use the WordPress permalink structure above. Leave a content structure empty to keep its default URL.' => '通常投稿には上部のWordPress標準のパーマリンク構造が適用されます。各コンテンツの構造を空欄にすると、既定のURLが使用されます。',
        'Custom field (%s)' => 'カスタムフィールド（%s）',
        'Use %s in the custom structure above to insert the value of the field named below. Choose a field whose values may be publicly visible in URLs.' => '上部のカスタム構造に %s を指定すると、下記のフィールドの値が挿入されます。URLで公開しても問題のない値を持つフィールドを選択してください。',
        'Custom field name' => 'カスタムフィールド名',
        'Fallback identifier' => '代替識別子',
        'Custom post types' => 'カスタム投稿タイプ',
        'Taxonomies' => 'タクソノミー',
        'Default' => '既定',
        'Custom field settings' => 'カスタムフィールド設定',
        'Redirect legacy permalinks' => '旧パーマリンクをリダイレクト',
        'Custom post types and taxonomies are not controlled by the regular WordPress post permalink setting. Check their rewrite settings before deactivating the plugin.' => 'カスタム投稿タイプとタクソノミーはWordPress標準の投稿パーマリンク設定では管理されません。プラグインを無効化する前に、それぞれのリライト設定を確認してください。',
        'The rewrite slug "%1$s" is shared by selected content types: %2$s. The conflicting saved selections were disabled.' => '選択されたコンテンツタイプでリライトスラッグ「%1$s」が重複しています: %2$s。競合する保存済みの設定を無効化しました。',
        'The rewrite slug "%1$s" is shared by selected content types: %2$s. Choose unique rewrite slugs before saving.' => '選択されたコンテンツタイプでリライトスラッグ「%1$s」が重複しています: %2$s。保存する前に異なるリライトスラッグを設定してください。',
        'ID (%s)' => 'ID（%s）',
        'Slug (%s)' => 'スラッグ（%s）',
        'Example URL:' => 'URLの例:',
        'Use the default WordPress URL.' => 'WordPress標準のURLを使用',
        'Visit the official website for documentation and configuration examples. Reviews and support for continued development are welcome.' => '使い方や設定例は公式サイトをご覧ください。レビューや開発へのご支援も歓迎しています。',
        'Website' => '公式サイト',
        'Review' => 'レビュー',
        'Sponsor' => 'Sponsor',
        'The previous permalink settings could not be migrated. Reload this page and try again before saving.' => '以前のパーマリンク設定を移行できませんでした。ページを再読み込みしてから、もう一度保存してください。',
        'Available tags:' => '利用可能なタグ:',
    ),
);

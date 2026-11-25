<?php
$home = home_url('/');
$logo = get_template_directory_uri() . '/assets/logo.svg';
$repo = 'https://github.com/dbazhenov/percona-test-blog-repo';
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
  <meta charset="<?php bloginfo('charset'); ?>">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<header class="site-header">
  <div class="wrap header-bar">
    <div class="brand">
      <a class="logo" href="<?php echo esc_url($home); ?>">
        <img src="<?php echo esc_url($logo); ?>" alt="Percona" width="193" height="41">
      </a>
      <span class="prototype-mark">wordpress prototype</span>
    </div>
    <button class="nav-toggle" type="button" aria-expanded="false" aria-controls="primary-nav">Menu</button>
    <nav class="primary-nav" id="primary-nav" aria-label="Primary">
      <a href="<?php echo esc_url($home); ?>"<?php echo (is_home() || is_front_page()) ? ' aria-current="page"' : ''; ?>>Blog</a>
      <a href="<?php echo esc_url($repo); ?>" target="_blank" rel="noopener">Repository</a>
      <a href="<?php echo esc_url($repo . '/blob/main/CONTRIBUTING.md'); ?>" target="_blank" rel="noopener">Contributing</a>
    </nav>
  </div>
</header>

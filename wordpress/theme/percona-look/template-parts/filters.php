<?php
$options = percona_look_filter_options();
$author = isset($_GET['percona_author']) ? sanitize_text_field(wp_unslash($_GET['percona_author'])) : '';
$category = isset($_GET['percona_category']) ? sanitize_text_field(wp_unslash($_GET['percona_category'])) : '';
?>
<form class="filters" action="<?php echo esc_url(home_url('/')); ?>" method="get">
  <label class="filter-field">
    <span class="filter-label">By Author</span>
    <select name="percona_author">
      <option value="">All</option>
      <?php foreach ($options['authors'] as $name) : ?>
        <option value="<?php echo esc_attr($name); ?>" <?php selected($author, $name); ?>><?php echo esc_html($name); ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <label class="filter-field">
    <span class="filter-label">By Category</span>
    <select name="percona_category">
      <option value="">All</option>
      <?php foreach ($options['categories'] as $name) : ?>
        <option value="<?php echo esc_attr($name); ?>" <?php selected($category, $name); ?>><?php echo esc_html($name); ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <label class="filter-search">
    <span class="screen-reader">Search</span>
    <input type="search" name="q" placeholder="Search" value="<?php echo esc_attr(isset($_GET['q']) ? sanitize_text_field(wp_unslash($_GET['q'])) : ''); ?>">
    <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.25" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M15.2 15.2 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
  </label>
</form>

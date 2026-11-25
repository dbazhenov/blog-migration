<?php
get_header();
$show_featured = is_home() && !is_paged() && !get_search_query() && empty($_GET['percona_author']) && empty($_GET['percona_category']);
?>
<?php if (is_home() && !is_paged() && !get_search_query()) : ?>
  <?php get_template_part('template-parts/hero'); ?>
<?php endif; ?>
<main class="listing">
  <div class="wrap">
    <?php if (is_search()) : ?>
      <h1 class="page-title">Search results for “<?php echo esc_html(get_search_query()); ?>”</h1>
    <?php elseif (is_archive()) : ?>
      <h1 class="page-title"><?php the_archive_title(); ?></h1>
    <?php endif; ?>
    <?php
    $shown_featured = false;
    if ($show_featured && have_posts()) {
        the_post();
        get_template_part('template-parts/featured');
        $shown_featured = true;
    }
    get_template_part('template-parts/filters');
    get_template_part('template-parts/grid', null, ['featured' => $shown_featured]);
    ?>
  </div>
</main>
<?php
get_footer();

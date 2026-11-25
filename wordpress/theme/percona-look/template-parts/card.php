<?php
$post = get_post();
if (!$post instanceof WP_Post) {
    return;
}
$cover = percona_look_cover_src($post);
$authors = percona_look_author_names($post);
$categories = percona_look_categories($post);
$tone = (int) $post->ID % 6;
?>
<article class="card" data-card data-author="<?php echo esc_attr(implode('|', $authors)); ?>" data-category="<?php echo esc_attr(implode('|', $categories)); ?>" data-text="<?php echo esc_attr(percona_look_card_text($post)); ?>">
  <a class="card-link" href="<?php the_permalink(); ?>">
    <span class="cover tone-<?php echo esc_attr((string) $tone); ?>">
      <?php if ($cover !== '') : ?>
        <img src="<?php echo esc_url($cover); ?>" alt="">
      <?php endif; ?>
    </span>
    <span class="card-meta">
      <span><?php echo esc_html(percona_look_kicker($post)); ?></span>
      <span class="sep" aria-hidden="true">|</span>
      <time datetime="<?php echo esc_attr(get_the_date('c')); ?>"><?php echo esc_html(get_the_date('F j, Y')); ?></time>
      <?php if ($authors !== []) : ?>
        <span class="sep" aria-hidden="true">|</span>
        <span><?php echo esc_html(implode(', ', $authors)); ?></span>
      <?php endif; ?>
    </span>
    <span class="card-title"><?php the_title(); ?></span>
  </a>
</article>

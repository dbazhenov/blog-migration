<?php
$post = get_post();
if (!$post instanceof WP_Post) {
    return;
}
$cover = percona_look_cover_src($post);
$authors = percona_look_author_names($post);
$categories = percona_look_categories($post);
$tone = (int) $post->ID % 6;
$excerpt = trim(wp_strip_all_tags(get_the_excerpt()));
?>
<article class="featured" data-featured data-author="<?php echo esc_attr(implode('|', $authors)); ?>" data-category="<?php echo esc_attr(implode('|', $categories)); ?>" data-text="<?php echo esc_attr(percona_look_card_text($post)); ?>">
  <div class="featured-copy">
    <p class="card-meta">
      <span><?php echo esc_html(percona_look_kicker($post)); ?></span>
      <span class="sep" aria-hidden="true">|</span>
      <time datetime="<?php echo esc_attr(get_the_date('c')); ?>"><?php echo esc_html(get_the_date('F j, Y')); ?></time>
      <?php if ($authors !== []) : ?>
        <span class="sep" aria-hidden="true">|</span>
        <span><?php echo esc_html(implode(', ', $authors)); ?></span>
      <?php endif; ?>
    </p>
    <h2><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
    <?php if ($excerpt !== '') : ?>
      <p><?php echo esc_html(wp_trim_words($excerpt, 36, '…')); ?></p>
    <?php endif; ?>
    <a class="button" href="<?php the_permalink(); ?>">Read More</a>
  </div>
  <a class="featured-media cover tone-<?php echo esc_attr((string) $tone); ?>" href="<?php the_permalink(); ?>" tabindex="-1" aria-hidden="true">
    <?php if ($cover !== '') : ?>
      <img src="<?php echo esc_url($cover); ?>" alt="">
    <?php endif; ?>
  </a>
</article>

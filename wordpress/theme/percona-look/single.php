<?php
get_header();
while (have_posts()) :
    the_post();
    $post = get_post();
    if (!$post instanceof WP_Post) {
        continue;
    }
    $cover = percona_look_cover_src($post);
    $tone = (int) $post->ID % 6;
    $authors = percona_look_author_names($post);
    $categories = percona_look_categories($post);
    $share = rawurlencode(get_permalink());
    $share_title = rawurlencode(get_the_title());
    ?>
    <main class="article">
      <div class="wrap post-hero">
        <div class="post-heading">
          <h1><?php the_title(); ?></h1>
          <p class="post-date"><time datetime="<?php echo esc_attr(get_the_date('c')); ?>"><?php echo esc_html(get_the_date('F j, Y')); ?></time></p>
          <?php if ($authors !== []) : ?>
            <p class="author-label">Author</p>
            <p class="author-name"><?php echo esc_html(implode(', ', $authors)); ?></p>
          <?php endif; ?>
          <?php if ($categories !== []) : ?>
            <p class="post-cats">
              <?php foreach ($categories as $name) : ?>
                <span><?php echo esc_html($name); ?></span>
              <?php endforeach; ?>
            </p>
          <?php endif; ?>
          <p class="share">
            <span>Share this Post:</span>
            <a href="<?php echo esc_url('https://www.linkedin.com/sharing/share-offsite/?url=' . $share); ?>" target="_blank" rel="noopener">LinkedIn</a>
            <a href="<?php echo esc_url('https://twitter.com/intent/tweet?url=' . $share . '&text=' . $share_title); ?>" target="_blank" rel="noopener">X</a>
          </p>
        </div>
        <div class="post-cover cover tone-<?php echo esc_attr((string) $tone); ?>">
          <?php if ($cover !== '') : ?>
            <img src="<?php echo esc_url($cover); ?>" alt="">
          <?php endif; ?>
        </div>
      </div>
      <div class="wrap">
        <div class="post-body">
          <?php echo percona_look_article_html($post); ?>
        </div>
      </div>
      <?php get_template_part('template-parts/byline'); ?>
      <?php
      $related_args = [
          'post_type' => 'post',
          'post_status' => ['publish', 'draft', 'future'],
          'posts_per_page' => 12,
          'post__not_in' => [$post->ID],
          'suppress_filters' => true,
      ];
      if (percona_look_has_imported()) {
          $related_args['meta_key'] = '_percona_blog_id';
      }
      $pool = get_posts($related_args);
      $related = [];
      $kicker = percona_look_kicker($post);
      foreach ($pool as $candidate) {
          if (!$candidate instanceof WP_Post) {
              continue;
          }
          if (percona_look_kicker($candidate) === $kicker) {
              $related[] = $candidate;
          }
          if (count($related) === 3) {
              break;
          }
      }
      if (count($related) < 3) {
          foreach ($pool as $candidate) {
              if (!$candidate instanceof WP_Post || in_array($candidate, $related, true)) {
                  continue;
              }
              $related[] = $candidate;
              if (count($related) === 3) {
                  break;
              }
          }
      }
      if ($related !== []) :
          ?>
          <div class="wrap related">
            <h2>Related posts</h2>
            <div class="cards">
              <?php
              global $post;
              foreach ($related as $post) {
                  setup_postdata($post);
                  get_template_part('template-parts/card');
              }
              wp_reset_postdata();
              ?>
            </div>
          </div>
      <?php endif; ?>
    </main>
    <?php
endwhile;
get_footer();

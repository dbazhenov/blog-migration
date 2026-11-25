<?php
$featured = isset($args) && is_array($args) && !empty($args['featured']);
if (have_posts()) :
    ?>
    <div class="cards">
      <?php
      while (have_posts()) :
          the_post();
          get_template_part('template-parts/card');
      endwhile;
      ?>
    </div>
    <?php
elseif (!$featured) :
    ?>
    <p class="empty">No posts yet. Sync the feed from Tools → Percona Blog Sync, then reload this page.</p>
    <?php
endif;
?>
<p class="filter-empty" hidden>No posts match these filters.</p>
<?php

the_posts_pagination([
    'mid_size' => 1,
    'prev_text' => '«',
    'next_text' => '»',
    'screen_reader_text' => 'Page navigation',
]);

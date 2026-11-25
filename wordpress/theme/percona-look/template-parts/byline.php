<?php
$post = get_post();
if (!$post instanceof WP_Post) {
    return;
}
$authors = percona_look_post_authors($post);
if ($authors === []) {
    return;
}
?>
<section class="byline">
  <h2><?php echo esc_html(count($authors) > 1 ? 'About the authors' : 'About the author'); ?></h2>
  <?php foreach ($authors as $author) : ?>
    <?php
    $role = array_values(array_filter(
        [$author['role'], $author['company']],
        static fn (string $part): bool => $part !== ''
    ));
    ?>
    <div class="byline-card<?php echo $author['avatar'] === '' ? ' no-avatar' : ''; ?>">
      <?php if ($author['avatar'] !== '') : ?>
        <img class="avatar" src="<?php echo esc_url($author['avatar']); ?>" alt="">
      <?php endif; ?>
      <div>
        <p class="byline-name">
          <?php if ($author['url'] !== '') : ?>
            <a href="<?php echo esc_url($author['url']); ?>"><?php echo esc_html($author['name']); ?></a>
          <?php else : ?>
            <?php echo esc_html($author['name']); ?>
          <?php endif; ?>
        </p>
        <?php if ($role !== []) : ?>
          <p class="byline-role"><?php echo esc_html(implode(', ', $role)); ?></p>
        <?php endif; ?>
        <?php if ($author['bio'] !== '') : ?>
          <div class="byline-bio"><?php echo wp_kses_post($author['bio']); ?></div>
        <?php endif; ?>
        <?php if ($author['linkedin'] !== '' || $author['github'] !== '') : ?>
          <p class="author-links">
            <?php if ($author['linkedin'] !== '') : ?>
              <a href="<?php echo esc_url($author['linkedin']); ?>">LinkedIn</a>
            <?php endif; ?>
            <?php if ($author['github'] !== '') : ?>
              <a href="<?php echo esc_url($author['github']); ?>">GitHub</a>
            <?php endif; ?>
          </p>
        <?php endif; ?>
      </div>
    </div>
  <?php endforeach; ?>
</section>

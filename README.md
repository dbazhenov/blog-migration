# Percona Blog prototype

[repository](repository/) is its own git repository, laid out the way `percona/blog` will be: `posts`, `authors`, and `tools` at the top. Clone it into that folder; it is not stored in this backup.

WordPress and the plugin live in this private repo, [dbazhenov/blog-migration](https://github.com/dbazhenov/blog-migration). An agent on a new machine should read [AGENTS.md](AGENTS.md) first.

| Folder | What it is |
| --- | --- |
| [repository](repository/) | The author-repository demo. This is what goes into git. |
| [plugin](plugin/) | The WordPress plugin for the demo. It goes to EC2, not into the posts repository. |
| [wordpress](wordpress/) | The WordPress stand. It goes to EC2, not into the posts repository. |

New articles are written only in `repository`. percona.community no longer receives them. Readers stay on percona.com/blog.

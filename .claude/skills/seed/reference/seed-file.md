# Seed file format

One JSON file per page or feature in `blueprint/seed/`. Every top-level key is
optional.

```json
{
  "media": {
    "hero-photo": { "file": "blueprint/reference/fills/3f2a.png", "alt": "Architect at a desk" }
  },
  "posts": [
    {
      "type": "page",
      "slug": "home",
      "title": "Home",
      "front_page": true,
      "sections": [
        {
          "layout": "hero",
          "fields": {
            "heading": "Spaces that work",
            "text": "<p>We design offices.</p>",
            "image": "@media:hero-photo",
            "button": { "url": "@url:page/contact", "title": "Contact us" },
            "items": [{ "title": "Strategy" }, { "title": "Design" }]
          }
        }
      ]
    },
    { "type": "page", "slug": "contact", "title": "Contact" },
    {
      "type": "project",
      "slug": "north-office",
      "title": "North Office",
      "excerpt": "A quiet workplace.",
      "thumbnail": "@media:hero-photo",
      "terms": { "project_category": ["Offices"] },
      "fields": { "client": "North", "gallery": ["@media:hero-photo"] }
    }
  ],
  "menus": {
    "primary": [
      { "title": "Home", "post": "page/home" },
      { "title": "Contact", "post": "page/contact", "children": [] },
      { "title": "Blog", "url": "https://example.com/" }
    ]
  },
  "settings": { "footer_text": "All rights reserved" }
}
```

## References

| Write | Becomes |
| --- | --- |
| `@media:<key>` | the attachment ID of an entry in `media`, imported once |
| `@url:<type>/<slug>` | the permalink of a post in this file or on the site |
| `@id:<type>/<slug>` | its ID, for ACF post object and relationship fields |

## Rules

- `layout` is the name in the page builder: snake_case for `acf-pro` and `scf`
  (`hero_split`), kebab-case for `native` (`hero-split`).
- Media files must be inside the theme folder. WordPress does not accept SVG
  uploads; theme icons belong in `assets/icons/`.
- Posts also accept `content` (HTML) and `status` (`publish` by default, used only
  on creation).
- An image field needs a `@media` reference, a link needs `url` and `title` (plus
  `"target": "_blank"` for a new tab), and a repeater needs a list.
- `menus` is keyed by menu location and used only when no menu is assigned there.
- A Theme Settings field is filled only when it is empty.
- Changing `title`, `sections`, or `fields` and running again updates the same post.
  Changing `slug` creates a new one.

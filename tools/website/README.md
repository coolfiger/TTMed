# TTMed website (ttmed.app)

Static site served by nginx from `website/` (see `deploy/nginx/`). No PHP, no external assets.

- Page content: `tools/website/pages/*.html` (front matter + body)
- Shared header, navigation, footer and call-to-action: `tools/website/build.py`
- Styles and script: `website/assets/site.css`, `website/assets/site.js`
- Specialty module list: `tools/website/specialties.json`, exported from the app so the
  website always matches the real modules.

Rebuild after editing:

    python3 tools/website/build.py

Refresh the specialty list after adding or changing a specialty module:

    php artisan tinker --execute='$o=[]; foreach (App\Specialties\SpecialtyRegistry::all() as $m) { $o[$m->key()] = ["name"=>$m->name(),"desc"=>$m->description(),"forms"=>array_column($m->forms(),"title"),"charts"=>array_column($m->charts(),"title")]; } file_put_contents("tools/website/specialties.json", json_encode($o, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));'
    python3 tools/website/build.py

The site's Content-Security-Policy allows only files from the site itself: no inline
`<script>` or `style="..."` attributes (the build fails if one is added).

# TTMed website (ttmed.app)

Static site served by nginx from `website/` (see `deploy/nginx/`). No PHP, no external assets.

- Page content: `tools/website/pages/*.html` (front matter + body)
- Shared header, navigation, footer and call-to-action: `tools/website/build.py`
- Styles and script: `website/assets/site.css`, `website/assets/site.js`
- Specialty module list: `tools/website/specialties.json`, exported from the app so the
  website always matches the real modules.

Every build also writes `website/sitemap.xml` and `website/robots.txt`. A page's date in the
sitemap only changes when its content changes (tracked in `sitemap-dates.json`); new pages are
added and deleted ones removed automatically. Pages listed in `NOINDEX` in `build.py` (the
thank-you page) are kept out of search results and the sitemap.

Rebuild after editing:

    python3 tools/website/build.py

Refresh the specialty list after adding or changing a specialty module:

    php artisan tinker --execute='$o=[]; foreach (App\Specialties\SpecialtyRegistry::all() as $m) { $o[$m->key()] = ["name"=>$m->name(),"desc"=>$m->description(),"forms"=>array_column($m->forms(),"title"),"charts"=>array_column($m->charts(),"title")]; } file_put_contents("tools/website/specialties.json", json_encode($o, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));'
    python3 tools/website/build.py

The free-trial and demo forms (`free-trial.html`, `demo.html`) post to `PLATFORM` in `build.py`
(https://platform.ttmed.app/signup), handled by `App\\Http\\Controllers\\Platform\\SignupController`.
`site.js` loads Google reCAPTCHA v3 with the site key from Platform → Settings.

The site's Content-Security-Policy allows only files from the site itself (plus reCAPTCHA): no inline
`<script>` or `style="..."` attributes (the build fails if one is added).

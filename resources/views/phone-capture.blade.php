<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Add documents</title>
    @vite(['resources/css/app.css'])
    <style>input, select { font-size: 16px !important; }</style>
</head>
<body class="bg-slate-100 min-h-screen text-slate-800">
<main class="max-w-lg mx-auto px-4 py-5 pb-28">

    <h1 class="text-xl font-bold">Add documents</h1>
    <div class="mt-3 rounded-xl bg-blue-600 text-white px-4 py-3">
        <p class="text-xs uppercase tracking-wide text-blue-100">Adding to the file of</p>
        <p class="text-lg font-semibold leading-tight">{{ $patient }}</p>
        <p class="text-sm text-blue-100 font-mono">{{ $number }}</p>
    </div>
    <p class="mt-2 text-xs text-slate-500">If this is not the right patient, stop and tell reception. This link stops working at {{ $expiresAt->format('g:i A') }}.</p>

    <section class="mt-5 rounded-xl bg-white border border-slate-200 p-4 space-y-3">
        <div>
            <label for="category" class="block text-sm font-medium text-slate-700">What is it?</label>
            <select id="category" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2.5 bg-white">
                <option value="">Choose a type (optional)</option>
                @foreach($categories as $c)
                    <option value="{{ $c->id }}">{{ $c->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="title" class="block text-sm font-medium text-slate-700">Name <span class="font-normal text-slate-400">(optional)</span></label>
            <input id="title" type="text" maxlength="200" placeholder="e.g. Chest X-ray, 2 Dec" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2.5">
        </div>
        <p class="text-xs text-slate-500">Each photo is saved as its own file. Several photos with the same name are numbered.</p>
    </section>

    <div class="mt-4 grid grid-cols-1 gap-3">
        <label class="flex items-center justify-center gap-2 rounded-xl bg-blue-600 active:bg-blue-700 text-white text-lg font-semibold py-4 cursor-pointer">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
            Take a photo
            <input id="camera" type="file" accept="image/*" capture="environment" class="sr-only">
        </label>
        <label class="flex items-center justify-center rounded-xl border border-slate-300 bg-white text-slate-700 font-medium py-3 cursor-pointer">
            Choose photos or PDFs from this phone
            <input id="picker" type="file" accept="image/*,application/pdf" multiple class="sr-only">
        </label>
    </div>

    <section class="mt-5">
        <h2 class="text-sm font-semibold text-slate-700">Added to the file <span id="count" class="text-slate-400 font-normal">({{ $count }})</span></h2>
        <ul id="list" class="mt-2 space-y-2"></ul>
        <p id="empty" class="mt-2 text-sm text-slate-400">Nothing yet. Take a photo of each page or X-ray.</p>
    </section>
</main>

<form method="POST" action="{{ route('tenant.capture.finish', $token) }}" class="fixed inset-x-0 bottom-0 bg-white/95 border-t border-slate-200 px-4 py-3">
    @csrf
    <div class="max-w-lg mx-auto">
        <button id="finish" type="submit" class="w-full rounded-xl bg-emerald-600 active:bg-emerald-700 text-white text-lg font-semibold py-3.5">Finished</button>
    </div>
</form>

<script>
(() => {
    const uploadUrl = @json(route('tenant.capture.upload', $token));
    const csrf = document.querySelector('meta[name=csrf-token]').content;
    const maxFiles = @json($maxFiles);
    const list = document.getElementById('list'), empty = document.getElementById('empty'), countEl = document.getElementById('count');
    let count = @json($count), queue = Promise.resolve(), sameName = {};

    // Shrink big phone photos before sending: faster on mobile data. The server re-encodes anyway.
    async function shrink(file) {
        if (file.type === 'application/pdf') return file;
        try {
            const bmp = await createImageBitmap(file);
            const scale = Math.min(1, 2400 / Math.max(bmp.width, bmp.height));
            const c = document.createElement('canvas');
            c.width = Math.round(bmp.width * scale); c.height = Math.round(bmp.height * scale);
            c.getContext('2d').drawImage(bmp, 0, 0, c.width, c.height);
            const blob = await new Promise(r => c.toBlob(r, 'image/jpeg', 0.85));
            return blob ? new File([blob], 'photo.jpg', { type: 'image/jpeg' }) : file;
        } catch { return file; }
    }

    function row(file) {
        empty.hidden = true;
        const li = document.createElement('li');
        li.className = 'flex items-center gap-3 rounded-xl bg-white border border-slate-200 p-2';
        const thumb = file.type === 'application/pdf'
            ? '<div class="w-14 h-14 rounded-lg bg-red-50 text-red-600 text-xs font-bold flex items-center justify-center">PDF</div>'
            : `<img src="${URL.createObjectURL(file)}" class="w-14 h-14 rounded-lg object-cover" alt="">`;
        li.innerHTML = thumb + '<div class="min-w-0 flex-1"><p class="name text-sm font-medium truncate"></p><p class="status text-xs text-slate-500">Waiting…</p></div>';
        list.prepend(li);
        return li;
    }

    function send(file) {
        const li = row(file);
        const status = li.querySelector('.status'), name = li.querySelector('.name');
        const cat = document.getElementById('category'), titleIn = document.getElementById('title');
        let title = titleIn.value.trim();
        if (title) { sameName[title] = (sameName[title] || 0) + 1; if (sameName[title] > 1) title += ' (' + sameName[title] + ')'; }
        const catId = cat.value, catName = cat.value ? cat.options[cat.selectedIndex].text : '';
        name.textContent = title || catName || 'Photo';

        const attempt = () => queue = queue.then(async () => {
            if (count >= maxFiles) { status.textContent = 'Limit reached. Ask reception for a new QR code.'; status.className = 'status text-xs text-red-600'; return; }
            status.textContent = 'Saving…'; status.className = 'status text-xs text-slate-500';
            const fd = new FormData();
            fd.append('file', await shrink(file)); fd.append('category_id', catId); fd.append('title', title);
            try {
                const res = await fetch(uploadUrl, { method: 'POST', body: fd, headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' } });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) throw new Error(data.message || (res.status === 419 ? 'This page timed out. Ask reception for a new QR code.' : 'Could not save. Check your connection.'));
                count = data.count; countEl.textContent = '(' + count + ')';
                name.textContent = data.title;
                status.textContent = '✓ Added to the file'; status.className = 'status text-xs font-semibold text-emerald-700';
            } catch (e) {
                status.innerHTML = '';
                status.className = 'status text-xs text-red-600';
                status.append(e.message + ' ');
                const retry = document.createElement('button'); retry.type = 'button'; retry.textContent = 'Try again';
                retry.className = 'underline font-semibold'; retry.onclick = attempt; status.append(retry);
            }
        });
        attempt();
    }

    for (const id of ['camera', 'picker']) {
        document.getElementById(id).addEventListener('change', e => {
            [...e.target.files].forEach(send);
            e.target.value = '';
        });
    }
})();
</script>
</body>
</html>

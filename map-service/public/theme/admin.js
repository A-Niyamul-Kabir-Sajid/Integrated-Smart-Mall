// Small helpers shared by the admin pages (ISM-193, ISM-194). Plain JavaScript, no build.
(function () {
    // Live search: <input type="search" data-filter="#rows"> hides the rows of #rows whose
    // data-search text does not contain every word typed. Submitting the form searches on the server too.
    document.querySelectorAll('input[data-filter]').forEach(function (field) {
        var rows = document.querySelector(field.dataset.filter);
        if (!rows) {
            return;
        }
        var apply = function () {
            var words = field.value.toLowerCase().split(/\s+/).filter(Boolean);
            rows.querySelectorAll('[data-search]').forEach(function (row) {
                var text = row.dataset.search.toLowerCase();
                row.hidden = !words.every(function (word) { return text.indexOf(word) !== -1; });
            });
        };
        field.addEventListener('input', apply);
        apply();
    });

    // Click to edit: a button.edit-name[data-edit="#form"] hides itself and shows the form, focused.
    document.querySelectorAll('button.edit-name[data-edit]').forEach(function (button) {
        var form = document.querySelector(button.dataset.edit);
        if (!form) {
            return;
        }
        var cancel = form.querySelector('[data-cancel]');
        button.addEventListener('click', function () {
            button.hidden = true;
            form.hidden = false;
            var input = form.querySelector('input:not([type=hidden])');
            if (input) {
                input.focus();
                input.select();
            }
        });
        if (cancel) {
            cancel.addEventListener('click', function () {
                form.hidden = true;
                button.hidden = false;
                button.focus();
            });
        }
    });

    // Click to copy: [data-copy] copies its text (or the value of data-copy when it has one).
    document.querySelectorAll('[data-copy]').forEach(function (element) {
        element.addEventListener('click', function () {
            var text = element.dataset.copy || element.textContent.trim();
            var done = function () {
                element.classList.add('copied');
                var note = element.getAttribute('data-copied') || 'Copied';
                element.setAttribute('title', note);
                setTimeout(function () { element.classList.remove('copied'); }, 1200);
            };
            if (navigator.clipboard && window.isSecureContext !== false) {
                navigator.clipboard.writeText(text).then(done, function () { fallback(text); done(); });
            } else {
                fallback(text);
                done();
            }
        });
    });

    function fallback(text) {
        var area = document.createElement('textarea');
        area.value = text;
        area.setAttribute('readonly', '');
        area.style.position = 'fixed';
        area.style.opacity = '0';
        document.body.appendChild(area);
        area.select();
        try { document.execCommand('copy'); } catch (error) { /* the text stays selectable */ }
        area.remove();
    }

    // Forms that ask before they are sent: <form data-confirm="Question?">.
    document.querySelectorAll('form[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (!window.confirm(form.dataset.confirm)) {
                event.preventDefault();
            }
        });
    });
})();

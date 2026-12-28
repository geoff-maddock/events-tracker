/* global EmbedLoader, everyPage */
/* exported App */
// toast.js (in the Vite bundle) defines window.notify; a top-level name here
// is a property of window too, hence the different one
var showToast = function (options) {
    if (typeof window.notify === 'function') {
        window.notify(options);
    }
};

// tell the visitor a request failed, and why when the status says so
var showRequestFailure = function (xhr, fallback) {
    var message = fallback;
    if (xhr && xhr.status === 401) {
        message = 'Please sign in to do that.';
    } else if (xhr && xhr.status === 419) {
        message = 'Your session has expired. Reload the page and try again.';
    } else if (xhr && xhr.status === 403) {
        message = "You don't have permission to do that.";
    } else if (xhr && xhr.status === 429) {
        message = 'Too many requests. Wait a moment and try again.';
    } else if (xhr && xhr.status === 0) {
        message = 'Could not reach the site. Check your connection and try again.';
    }
    showToast({ title: 'Something went wrong', message: message, level: 'error' });
};

// App - some basic app functions for interactions
var App = (function () {
    // once: these listen on document, which stays when the page changes without a reload (#2607)
    var init = function () {
        this.setupAjaxAction(document);
        this.setupPostLinks();
        this.setupNameToSlug();
    };

    // for each page
    var initPage = function () {
        this.setupControls();
        $('.auto-submit').autoSubmit();
        this.loadEmbeds();
    };


    // load embeded audio code with caching support
    var loadEmbed = function ($container) {
        var url = $container.attr('data-url');
        var slug = $container.attr('data-slug');
        var resourceType = $container.attr('data-resource-type') || 'events';
        var endpoint = $container.attr('data-endpoint') || 'minimal-embeds';

        // Use EmbedLoader with caching if available and slug is provided
        if (typeof EmbedLoader !== 'undefined' && slug) {
            EmbedLoader.load(resourceType, slug, {
                endpoint: endpoint,
                version: $container.attr('data-version'),
                onSuccess: function (embeds) {
                    if (embeds && embeds.length > 0) {
                        // Cards render at most one player. The server caps this too,
                        // but localStorage entries cached before that cap can still
                        // hold several, so trim here as well.
                        var list = endpoint === 'embeds' ? embeds : embeds.slice(0, 1);
                        var html = list.map(function (embed) {
                            return endpoint === 'embeds'
                                ? '<div class="rounded-lg overflow-hidden">' + embed + '</div>'
                                : embed;
                        }).join('');
                        // a page's Audio card keeps its heading: the players go
                        // where the spinner was
                        var $body = $container.find('[data-embed-body]');
                        ($body.length ? $body : $container).html(html);
                        // the players are other sites' markup: name a frame that has no title
                        $container.find('iframe:not([title])').attr('title', 'Audio player');
                        $container.removeClass('playlist-id hidden');
                    } else if (endpoint === 'embeds') {
                        // the page reserved an Audio card for players that turned out
                        // not to exist: no card is better than a bare heading (#2510)
                        $container.remove();
                    }
                },
                onError: function () {
                }
            }).catch(function () {
                // already reported through onError
            });
        } else if (url) {
            // Fallback to original AJAX behavior for backward compatibility
            $.ajax({
                url: url
            }).done(function (data) {
                // load results into the applicable position if data exists
                if (data.Success && data.Success.trim() !== '') {
                    if (endpoint === 'embeds') {
                        // the response is the whole Audio card, so it takes the
                        // placeholder's place instead of sitting inside it
                        $container.replaceWith(data.Success);
                    } else {
                        $container.html(data.Success);
                        $container.removeClass('playlist-id hidden');
                    }
                } else if (endpoint === 'embeds') {
                    $container.remove();
                }
            }).fail(function () {
                // an embed that doesn't load leaves the card as it was; nothing to tell the visitor
            });
        }
    };

    // One observer for the life of the page: loadEmbeds() runs again whenever cards
    // are added (infinite scroll, day panels), and must not watch a card twice.
    var embedObserver = null;
    var embedsWaiting = [];

    var getEmbedObserver = function () {
        if (embedObserver === null && 'IntersectionObserver' in window) {
            // start a little before the card arrives, so the player is there when it does
            embedObserver = new IntersectionObserver(function (entries) {
                entries.forEach(function (entry) {
                    if (!entry.isIntersecting) {
                        return;
                    }
                    embedObserver.unobserve(entry.target);
                    embedsWaiting = embedsWaiting.filter(function (item) {
                        if (item.watched !== entry.target) {
                            return true;
                        }
                        loadEmbed(item.$container);
                        return false;
                    });
                });
            }, { rootMargin: '300px 0px' });
        }
        return embedObserver;
    };

    var loadEmbeds = function () {
        // drop cards that have since been replaced, so they can be collected
        embedsWaiting = embedsWaiting.filter(function (item) {
            if (document.body.contains(item.watched)) {
                return true;
            }
            embedObserver.unobserve(item.watched);
            return false;
        });

        $('body div.playlist-id').not('[data-embed-requested]').each(function () {
            // Hold onto the element itself rather than looking it back up by id:
            // a page can carry more than one placeholder with the same id (e.g. an
            // entity page whose event card and Audio section both key off the same
            // record), and $('#id') would resolve every loader to the first match.
            var $container = $(this);
            // compact rows hide a card's player (#2512): don't fetch one nobody can
            // see. The card stays unmarked, so switching to the grid loads it.
            var $slot = $container.closest('.card-minimal-playlist');
            if ($slot.length && $slot.css('display') === 'none') {
                return;
            }
            var observer = this.hasAttribute('data-lazy') ? getEmbedObserver() : null;
            // The placeholder is display:none until it has a player, and an element
            // that is not rendered never reports as scrolled into view, so watch the
            // card around it. A card in a hidden panel reports once the panel opens.
            var watched = observer ? $container.closest('.card-minimal-playlist').parent().get(0) : null;

            $container.attr('data-embed-requested', '');

            // list cards (data-lazy) wait until they are scrolled near; everything
            // else, and any browser without IntersectionObserver, loads right away
            if (watched) {
                embedsWaiting.push({ watched: watched, $container: $container });
                observer.observe(watched);
            } else {
                loadEmbed($container);
            }
        });
    };

    var select2Loading = null;

    var loadSelect2 = function () {
        select2Loading = select2Loading || $.ajax({
            url: 'https://cdn.jsdelivr.net/npm/select2@4.0.13/dist/js/select2.full.min.js',
            dataType: 'script',
            cache: true
        });
        return select2Loading;
    };

    // A long list is not in the page: fetch it the first time its dropdown is
    // opened, then open it (#2593). Until then the select holds what is chosen.
    var loadOptionsOnOpen = function ($select) {
        var url = $select.attr('data-options-url');
        var state = 'waiting';

        // set-up can run twice on one field; one listener is enough
        if (!url || $select.data('optionsOnOpen')) {
            return;
        }
        $select.data('optionsOnOpen', true);

        $select.on('select2:opening', function (e) {
            if (state === 'loaded') {
                return;
            }
            e.preventDefault();
            if (state === 'loading') {
                return;
            }
            state = 'loading';
            var $box = $select.next('.select2-container').attr('aria-busy', 'true');

            $.ajax({ url: url, dataType: 'json' }).done(function (rows) {
                var chosen = [].concat($select.val() || []);
                var listed = Object.create(null);
                var options = document.createDocumentFragment();

                rows.forEach(function (row) {
                    listed[row[0]] = true;
                    options.appendChild(new Option(row[1], row[0], false, chosen.indexOf(row[0]) !== -1));
                });
                // keep the blank option, and a chosen one the list doesn't have
                $select.find('option').filter(function () {
                    return listed[this.value];
                }).remove();
                $select.append(options);

                state = 'loaded';
                $select.select2('open');
                // a multi-select is typed into while closed: search for what is there
                $box.find('.select2-search__field').filter(function () {
                    return this.value !== '';
                }).trigger('input');
            }).fail(function (xhr) {
                state = 'waiting';
                showRequestFailure(xhr, 'The list could not be loaded. Open it again to retry.');
            }).always(function () {
                $box.removeAttr('aria-busy');
            });
        });
    };

    var setupSelect2 = function ($elements) {
        $elements.each(function () {
            var $this = $(this);
            $this.select2({
                placeholder: $this.data('placeholder'),
                tags: $this.data('tags'),
                allowClear: true,
                width: '100%',
                theme: $this.data('theme') || 'tailwind',
            });
            loadOptionsOnOpen($this);
        });
    };

    var setupControls = function (target) {
        if (typeof target === 'undefined' || !target) {
            target = 'body';
        }

        // select2; the layout only includes it on pages that declare select2.include,
        // so fetch it here if this page has a .select2 field without it (#2175)
        var $select2 = $(target + ' .select2');
        if ($select2.length && !$.fn.select2) {
            loadSelect2().then(function () { setupSelect2($select2); });
        } else {
            setupSelect2($select2);
        }

    };

    // ask for the analytics events of a request, where this page has analytics to send them
    // with (partials/analytics); not asked for, they are sent by the next page
    var funnelHeader = function () {
        return window.sendFunnelEvents ? { 'X-Funnel-Events': '1' } : {};
    };

    var passFunnelEvents = function (header) {
        if (header) window.sendFunnelEvents(JSON.parse(header));
    };

    // ajax submit follow
    var setupAjaxAction = function (init) {
        $(init).on('click', 'a.ajax-action', function (e) {
            e.preventDefault();
            let target = $(this).data("target");
            $.ajax({
                url: $(this).attr('href'),
                // follow/attend change state, so they are POST routes with a CSRF token (#2166)
                type: 'POST',
                headers: Object.assign({ 'X-CSRF-TOKEN': csrfToken() }, funnelHeader()),
            }).done(function (data, status, xhr) {
                passFunnelEvents(xhr.getResponseHeader('X-Funnel-Events'));
                // a signed-out or expired session answers with the login page, not JSON
                if (!data || typeof data !== 'object' || data.Success === undefined) {
                    showRequestFailure(null, "That didn't work. You may need to sign in again.");
                    return;
                }
                $(target).replaceWith(data.Success);
                showToast({ title: 'Success', message: data.Message, level: 'success' });
            }).fail(function (xhr) {
                showRequestFailure(xhr, "That didn't work. Please try again.");
            });
        });
    };

    var csrfToken = function () {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    };

    // submit a POST to url as a regular form, carrying the CSRF token
    var postTo = function (url) {
        var form = document.createElement('form');
        form.method = 'POST';
        form.action = url;
        form.style.display = 'none';
        var token = document.createElement('input');
        token.type = 'hidden';
        token.name = '_token';
        token.value = csrfToken();
        form.appendChild(token);
        document.body.appendChild(form);
        // the page a follow leads back to can change without a reload (#2607)
        form.dataset.turbo = 'true';
        form.requestSubmit();
    };

    // <a href="..." data-method="post"> links (follow, attend, like, lock, admin user
    // actions) keep their markup but submit as POST, since those routes change state (#2166).
    // [data-confirm] links are handled by the confirm modal in bootstrap.js, .ajax-action links above.
    var setupPostLinks = function () {
        $(document).on('click', 'a[data-method]', function (e) {
            if ($(this).is('[data-confirm], .ajax-action')) {
                return;
            }
            e.preventDefault();
            postTo($(this).attr('href'));
        });
    };

    const kebabCase = str => str.match(/[A-Z]{2,}(?=[A-Z][a-z0-9]*|\b)|[A-Z]?[a-z0-9]*|[A-Z]|[0-9]+/g)
        .filter(Boolean)
        .map(x => x.toLowerCase())
        .join('-')

    // when a value is typed in a name input, update the slug input with the kebab-case-name
    var setupNameToSlug = function () {
        $(document).on('keyup', '#name', function (e) {
            var content = kebabCase(e.target.value)
            // if content starts with a number, prepend a letter
            if (content.match(/^[0-9]/)) {
                content = 'a-' + content;
            }

            $('input#slug').val(content);
        })
    }

    return {
        init: init,
        initPage: initPage,
        setupControls: setupControls,
        setupAjaxAction: setupAjaxAction,
        setupPostLinks: setupPostLinks,
        postTo: postTo,
        setupNameToSlug: setupNameToSlug,
        loadEmbeds: loadEmbeds,
    };
})();

// init app module on document load
App.init();
everyPage(function () {
    App.initPage();
});

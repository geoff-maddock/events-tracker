{{--
    The calendar of the calendar pages (#2514): FullCalendar on the site's theme
    (its styles are .calendar-tw in resources/css/tailwind.css), fed per visible
    range from a JSON feed.

        @include('partials.calendar-tw', ['feedUrl' => $calendarFeedUrl, 'initialDate' => $initialDate])

    feedUrl      string        the feed FullCalendar asks for each range (it adds start and end)
    initialDate  string|null   the date to open on; today when left out
    going        bool          the feed marks the events the viewer is going to (default true)

    An item of the feed is an event, a series' next date (`kind: series`, or a
    /series/ url) or an event the viewer is going to (`attending`); the dot in
    front of each title and the legend say which. Month view shows the title
    first and a short time after it, three to a day and "+N more" past that.
    Clicking a date opens that day's view.
    Under 640px it opens as a list of the week.
--}}
<div class="calendar-tw bg-card rounded-lg border border-border shadow-sm p-3 sm:p-4">
    <div id="calendar"></div>
    <ul class="calendar-legend-tw" aria-label="What the dots mean">
        <li><span class="calendar-dot-tw" aria-hidden="true"></span>Event</li>
        <li><span class="calendar-dot-tw calendar-dot-series-tw" aria-hidden="true"></span>Series, next date</li>
        @if (($going ?? true) && auth()->check())
        <li><span class="calendar-dot-tw calendar-dot-going-tw" aria-hidden="true"></span>You're going</li>
        @endif
    </ul>
</div>

<script>
(function () {
    var PHONE = 640, TABLET = 1024;
    // the hour grids open on the afternoon and evening, where the shows are, not at midnight
    var SCROLL_TIME = '15:00:00';
    // said to a screen reader in front of the title, where the dot is only seen
    var KIND_LABELS = { series: 'Series, next date: ', going: "You're going: " };

    // a list under 640px, where a month grid can't be read; the week up to 1024px
    function viewFor(width) {
        if (width < PHONE) return 'listWeek';
        if (width < TABLET) return 'timeGridWeek';
        return 'dayGridMonth';
    }

    // the toolbar's views: no month grid offered on a phone's width either way round
    function toolbarFor(width) {
        return {
            left: 'prev,next today',
            center: 'title',
            right: width < PHONE ? 'listWeek,timeGridDay,dayGridMonth' : 'dayGridMonth,timeGridWeek,timeGridDay,listWeek',
        };
    }

    // the hour grids scroll inside a box sized to the window; month and list grow with their content
    function heightFor(viewType) {
        if (viewType.indexOf('timeGrid') !== 0) return 'auto';
        return Math.max(window.innerHeight - 200, 500);
    }

    // "8p", "8:30p": short enough to leave the bar to the title
    function shortTime(date) {
        if (!date) return '';
        var h = date.getHours(), m = date.getMinutes();
        return (h % 12 || 12) + (m ? ':' + String(m).padStart(2, '0') : '') + (h < 12 ? 'a' : 'p');
    }

    function kindOf(event) {
        var props = event.extendedProps || {};
        if (props.attending) return 'going';
        if (props.kind === 'series' || (event.url || '').indexOf('/series/') === 0) return 'series';
        return 'event';
    }

    function el(tag, className, text) {
        var node = document.createElement(tag);
        node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    }

    // title first, then the time: the dot says what kind of thing it is
    function eventContent(info) {
        var kindLabel = KIND_LABELS[kindOf(info.event)];

        // the list view has its own time column and dot; its title is the row's link, as FullCalendar's own is,
        // so the row can be reached by keyboard and opened in a new tab
        if (info.view.type.indexOf('list') === 0) {
            var link = el(info.event.url ? 'a' : 'span', 'calendar-event-title-tw', info.event.title);
            if (info.event.url) link.href = info.event.url;
            if (kindLabel) link.prepend(el('span', 'sr-only', kindLabel));
            return { domNodes: [link] };
        }

        var frame = el('div', 'calendar-event-tw');
        frame.appendChild(el('span', 'calendar-dot-tw'));
        if (kindLabel) frame.appendChild(el('span', 'sr-only', kindLabel));
        frame.appendChild(el('span', 'calendar-event-title-tw', info.event.title));
        var time = info.view.type === 'dayGridMonth'
            ? (info.isStart ? shortTime(info.event.start) : '')
            : info.timeText;
        if (time) frame.appendChild(el('span', 'calendar-event-time-tw', time));

        return { domNodes: [frame] };
    }

    function start(signal) {
        var calendarEl = document.getElementById('calendar');
        if (!calendarEl) return;
        // the library comes from a CDN: say so when it didn't arrive, in the box and as a toast
        if (!window.FullCalendar) {
            calendarEl.appendChild(el('p', 'text-sm text-muted-foreground py-8 text-center', "The calendar couldn't be loaded. Reload the page to try again."));
            if (window.notify) window.notify({ title: 'Calendar', message: "The calendar couldn't be loaded.", level: 'error' });
            return;
        }

        var initialView = viewFor(window.innerWidth);
        var feedFailed = false;
        var calendar = new FullCalendar.Calendar(calendarEl, {
            headerToolbar: toolbarFor(window.innerWidth),
            buttonText: { today: 'Today', month: 'Month', week: 'Week', day: 'Day', list: 'List' },
            initialView: initialView,
            events: { url: @json($feedUrl) },
            // the feed's bar colours are not used: every bar is the theme's, and the dot says what it is
            eventDataTransform: function (data) {
                delete data.backgroundColor;
                delete data.borderColor;
                return data;
            },
            height: heightFor(initialView),
            @if (!empty($initialDate))
            initialDate: @json($initialDate),
            @endif
            eventDisplay: 'block',
            scrollTime: SCROLL_TIME,
            // a list row gives the start only: "9:00pm - 12:00am" takes three lines of a phone's time column
            views: { list: { displayEventEnd: false } },
            dayMaxEvents: 3,
            // a date (a month cell's number, a week or list heading) is a link that opens the day view
            navLinks: true,
            // Require an event to run until at least 6 AM of the next day before it
            // renders on that day, so late-night events that spill past midnight
            // don't appear duplicated on the following calendar cell.
            nextDayThreshold: '06:00:00',
            eventTimeFormat: { hour: 'numeric', minute: '2-digit', meridiem: 'short' },
            noEventsContent: 'Nothing listed for these days.',
            // an empty grid would read as "no events": say the feed failed (once, not per retry of a range)
            eventSourceFailure: function () {
                if (feedFailed) return;
                feedFailed = true;
                if (window.notify) window.notify({ title: 'Calendar', message: "The events couldn't be loaded. Reload the page to try again.", level: 'error' });
            },
            eventSourceSuccess: function () { feedFailed = false; },
            eventClassNames: function (info) { return ['calendar-kind-' + kindOf(info.event)]; },
            eventContent: eventContent,
            // a plain click is a page change like any other link's (#2607); a new tab stays the browser's to open
            eventClick: function (info) {
                var click = info.jsEvent;
                if (!info.event.url || click.defaultPrevented || click.metaKey || click.ctrlKey || click.shiftKey) return;
                click.preventDefault();
                visitPage(info.event.url);
            },
            eventDidMount: function (info) {
                // the whole title, for a bar that cuts it short
                info.el.setAttribute('title', info.event.title);
            },
            datesSet: function (info) { fitHeight(info.view.type); },
        });
        // Month and list have no height of their own, so an hour grid opened from one of them is drawn
        // before it has a box to scroll in and FullCalendar's scrollTime is lost: scroll once it has one.
        var height = heightFor(initialView);
        function fitHeight(viewType) {
            var next = heightFor(viewType);
            if (next === height) return;
            var wasAuto = height === 'auto';
            height = next;
            calendar.setOption('height', next);
            if (wasAuto) requestAnimationFrame(function () { calendar.scrollToTime(SCROLL_TIME); });
        }

        calendar.render();
        signal.addEventListener('abort', function () { calendar.destroy(); });

        var width = window.innerWidth, resizeTimeout;
        window.addEventListener('resize', function () {
            clearTimeout(resizeTimeout);
            resizeTimeout = setTimeout(function () {
                // crossing the phone width (a rotation, a dragged window) changes the views on offer. The view
                // itself only changes when the window got too narrow for it: the week's hour grid has no button
                // there. A view the visitor picked that still fits is left alone.
                if ((width < PHONE) !== (window.innerWidth < PHONE)) {
                    calendar.setOption('headerToolbar', toolbarFor(window.innerWidth));
                    if (window.innerWidth < PHONE && calendar.view.type === 'timeGridWeek') calendar.changeView('listWeek');
                }
                width = window.innerWidth;
                fitHeight(calendar.view.type);
            }, 150);
        }, { signal: signal });
    }

    onPage(function (signal) {
        // after a page change without a reload (#2607) the library can still be on its way
        var library = document.querySelector('script[src*="fullcalendar"]');
        if (window.FullCalendar || !library || library.dataset.failed) {
            start(signal);
            return;
        }
        ['load', 'error'].forEach(function (outcome) {
            library.addEventListener(outcome, function () { start(signal); }, { once: true, signal: signal });
        });
    });
})();
</script>

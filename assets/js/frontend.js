/**
 * Calendar filter, timeframe shortcuts and search for the list/grid layouts,
 * plus the "load more" paging that appends the next time window.
 *
 * Every one of them answers twice: first in the browser, over the items already
 * in the DOM, so the list reacts instantly and keeps working even when the
 * request below fails or is slow — then from the server, which is the only side
 * that can see past the month window the page loaded. All of it goes over one
 * public read-only endpoint that needs no nonce, because the shortcode's
 * server-rendered output has to survive full-page caching and an embedded nonce
 * would go stale inside it (see EventsEndpoint).
 *
 * Event delegation on `document` means all of it works for every [ctp_events]
 * instance on the page — including cards appended after load — without having to
 * (re-)bind listeners per instance.
 */
(function () {
	'use strict';

	// Optimierungs-Plugins können die Datei doppelt ausliefern; die Listener
	// hängen am document und wären dann doppelt angemeldet.
	if (window.ctpFrontendLoaded) {
		return;
	}
	window.ctpFrontendLoaded = true;

	/**
	 * Reads the active calendar filter, whichever UI produced it — the plain
	 * <select> (partials/toolbar.php) or an active eventfinder button
	 * (partials/eventfinder.php, mutually exclusive with the select, see
	 * EventListRenderer::render()).
	 */
	function activeCalendarId(container) {
		var select = container.querySelector('.ctp-events__filter');
		if (select) {
			return select.value;
		}

		var activeButton = container.querySelector('[data-ctp-finder-calendar].ctp-events__finder-btn--active');

		return activeButton ? activeButton.getAttribute('data-ctp-finder-calendar') : '';
	}

	/**
	 * Der gewaehlte Tag (seit 2.3), gleich aus welcher Leiste: die Auswahl
	 * neben dem Kalenderfilter (partials/toolbar.php) oder ein Knopf der
	 * Tag-Reihe im Eventfinder. '' heisst „Alle".
	 */
	function activeTagId(container) {
		var select = container.querySelector('.ctp-events__filter-tag');
		if (select) {
			return select.value;
		}

		var activeButton = container.querySelector('[data-ctp-finder-tag].ctp-events__finder-btn--active');

		return activeButton ? activeButton.getAttribute('data-ctp-finder-tag') : '';
	}

	/**
	 * Ob ein Termin den Tag traegt - `data-ctp-tags` ist eine Liste von IDs,
	 * mit Leerzeichen getrennt (partials/event-list-items.php).
	 */
	function hasTag(item, tagId) {
		return (' ' + (item.getAttribute('data-ctp-tags') || '') + ' ').indexOf(' ' + tagId + ' ') !== -1;
	}

	/**
	 * Reads the active eventfinder timeframe button ("week"/"weekend"/"month"),
	 * or '' for "Jederzeit"/no eventfinder at all.
	 */
	function activeTimeframe(container) {
		var activeButton = container.querySelector('[data-ctp-finder-timeframe].ctp-events__finder-btn--active');

		return activeButton ? activeButton.getAttribute('data-ctp-finder-timeframe') : '';
	}

	/**
	 * Parses a "Y-m-d" date-only string (see EventFormatter::dateKey()) into a
	 * local-midnight Date. Deliberately not `new Date('Y-m-d')` — per the ES5
	 * spec, a date-only ISO string parses as UTC midnight, which can shift the
	 * date by a day once compared against a local "today" west of UTC.
	 */
	function parseDateKey(value) {
		var parts = (value || '').split('-');
		if (parts.length !== 3) {
			return null;
		}

		return new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]));
	}

	function startOfToday() {
		var today = new Date();
		today.setHours(0, 0, 0, 0);

		return today;
	}

	/**
	 * "week"/"weekend"/"month" as [from, to] Date ranges (inclusive, local
	 * midnight), anchored on today rather than the calendar week/month's own
	 * start — events are already upcoming-only (EventQueryCache::findUpcoming()),
	 * so a range reaching back to Monday or the 1st would just match nothing
	 * extra there.
	 */
	function timeframeRange(timeframe) {
		var today = startOfToday();
		var day = today.getDay();
		var monday = new Date(today);
		monday.setDate(today.getDate() + (day === 0 ? -6 : 1 - day));
		var sunday = new Date(monday);
		sunday.setDate(monday.getDate() + 6);

		if (timeframe === 'week') {
			return { from: today, to: sunday };
		}

		if (timeframe === 'weekend') {
			var saturday = new Date(monday);
			saturday.setDate(monday.getDate() + 5);

			return { from: saturday < today ? today : saturday, to: sunday };
		}

		if (timeframe === 'month') {
			var monthEnd = new Date(today.getFullYear(), today.getMonth() + 1, 0);

			return { from: today, to: monthEnd };
		}

		return null;
	}

	function matchesTimeframe(dateKey, timeframe) {
		if (timeframe === '') {
			return true;
		}

		var date = parseDateKey(dateKey);
		var range = timeframeRange(timeframe);
		if (!date || !range) {
			return true;
		}

		return date >= range.from && date <= range.to;
	}

	/**
	 * Re-applies the calendar filter, timeframe (eventfinder only) and search
	 * box together — a single pass so an item hidden by one stays hidden,
	 * instead of independent handlers fighting over the same `hidden`
	 * attribute. Also updates month-divider visibility (a divider whose whole
	 * month is now empty must disappear too, see updateMonthDividers()) and
	 * the "nothing found" message.
	 */
	function applyToolbarState(container) {
		var searchInput = container.querySelector('.ctp-events__search-input');
		var calendarId = activeCalendarId(container);
		var tagId = activeTagId(container);
		var timeframe = activeTimeframe(container);
		var query = searchInput ? searchInput.value.trim().toLowerCase() : '';
		// Once the server has answered (see refreshFromServer()), the list *is*
		// the answer and re-filtering it here could only ever take away from it.
		// That is not hypothetical: the timeframe bounds are computed from the
		// browser's clock here and from the site's clock there, so for a visitor
		// in another timezone this pass would hide events at the edges of a
		// range the server deliberately included.
		var serverAnswered = container.classList.contains('ctp-events--searching');

		var items = container.querySelectorAll('[data-ctp-calendar]');

		items.forEach(function (item) {
			var matchesCalendar = calendarId === '' || item.getAttribute('data-ctp-calendar') === calendarId;
			var matchesTag = tagId === '' || hasTag(item, tagId);
			var matchesSearch = query === '' || (item.getAttribute('data-ctp-search') || '').indexOf(query) !== -1;
			var matchesRange = matchesTimeframe(item.getAttribute('data-ctp-start'), timeframe);
			var visible = serverAnswered || (matchesCalendar && matchesTag && matchesSearch && matchesRange);

			item.hidden = !visible;
		});

		updateMonthDividers(container);
		updateEmptyMessage(container);
	}

	/*
	 * Ansagen für Vorleseprogramme (partials/status.php): eine unsichtbare
	 * Zeile je Einbindung. Geleert und erst nach einer kurzen Pause neu gesetzt,
	 * damit auch derselbe Text noch einmal gesagt wird; je Container ein Timer,
	 * es zählt nur der letzte Stand. Ohne Zeile (Seite aus dem Cache, eigene
	 * Vorlage) passiert nichts.
	 */
	var ANNOUNCE_DELAY = 150;
	var announceTimers = new WeakMap();

	function announce(container, text, delay) {
		var status = container.querySelector('.ctp-events__status');
		if (!status || !text) {
			return;
		}

		clearTimeout(announceTimers.get(container));
		status.textContent = '';
		announceTimers.set(container, setTimeout(function () {
			status.textContent = text;
		}, delay || ANNOUNCE_DELAY));
	}

	function statusTexts(container) {
		var status = container.querySelector('.ctp-events__status');

		try {
			return JSON.parse(status.getAttribute('data-ctp-status-texts') || '{}');
		} catch (error) {
			return {};
		}
	}

	function formatCount(template, count) {
		return (template || '').replace('%d', String(count));
	}

	function countText(container, count) {
		var texts = statusTexts(container);

		if (count === 0) {
			return texts.none;
		}

		return formatCount(count === 1 ? texts.one : texts.many, count);
	}

	function visibleItems(container) {
		return Array.prototype.filter.call(container.querySelectorAll('[data-ctp-calendar]'), function (item) {
			return !item.hidden;
		});
	}

	/**
	 * Sagt, was die Liste nach Filter oder Suche zeigt. Ein Ausblick
	 * (partials/timeframe-outlook.php) sagt selbst, was los ist - sein Text
	 * ersetzt die Zahl.
	 */
	function announceList(container) {
		var outlook = container.querySelector('.ctp-events__outlook');

		announce(container, outlook
			? outlook.textContent.replace(/\s+/g, ' ').trim()
			: countText(container, visibleItems(container).length));
	}

	// Written by the server search further down, read by updateEmptyMessage().
	var pendingRequests = new WeakMap();

	/**
	 * "Keine Termine gefunden" — but only once that is actually established.
	 *
	 * The client-side pass above can empty the list for a question the server
	 * is about to answer with events: pick a topic whose next date lies beyond
	 * the loaded window and nothing in the DOM matches it, so for the second or
	 * so until the answer arrives the visitor is told there is nothing — the
	 * very dead end the topic list was trimmed to avoid. While a request is in
	 * flight the message therefore stays down; an empty list is only reported
	 * when nobody is still looking.
	 */
	function updateEmptyMessage(container) {
		var message = container.querySelector('.ctp-events__toolbar-empty');
		if (!message) {
			return;
		}

		var visibleCount = 0;
		container.querySelectorAll('[data-ctp-calendar]').forEach(function (item) {
			if (!item.hidden) {
				visibleCount += 1;
			}
		});

		message.hidden = visibleCount !== 0 || pendingRequests.has(container);
	}

	/**
	 * Hides a month divider when every item between it and the next divider
	 * (or the end of the list) is currently hidden — otherwise an active
	 * filter/search can leave a "August 2026" heading floating above zero
	 * visible events.
	 */
	function updateMonthDividers(container) {
		var dividers = container.querySelectorAll('.ctp-events__month-divider');

		dividers.forEach(function (divider) {
			var hasVisibleItem = false;
			var sibling = divider.nextElementSibling;

			while (sibling && !sibling.classList.contains('ctp-events__month-divider')) {
				if (sibling.hasAttribute('data-ctp-calendar') && !sibling.hidden) {
					hasVisibleItem = true;
					break;
				}
				sibling = sibling.nextElementSibling;
			}

			divider.hidden = !hasVisibleItem;
		});
	}

	/**
	 * Gruppenfinder (partials/group-finder.php): Alle Gruppen stehen schon in
	 * der Seite, gefiltert wird also nur hier und ohne Anfrage. Die Reihen
	 * greifen zusammen - eine Gruppe bleibt, wenn sie zu jeder gewaehlten
	 * Reihe und zur Suche passt.
	 *
	 * Die Beitraege (partials/post-finder.php) laufen ueber denselben Weg: Ihre
	 * Liste traegt ebenfalls `ctp-groups`, Zellen und Knoepfe dieselben
	 * data-ctp-group-*-Attribute. Dazu kommt nur das Nachladen (post-more.php):
	 * Von den Treffern sind dann so viele sichtbar, wie bisher angefordert.
	 */
	var shownCounts = new WeakMap();

	function isGroupList(container) {
		return container.classList.contains('ctp-groups');
	}

	/**
	 * Dieselbe Regel wie GroupListRenderer::finderMatches(): Die Zielgruppe
	 * „Jeder" steht an der Zelle als leerer Wert und passt zu jeder Auswahl,
	 * Kategorie und Wochentag muessen genau passen.
	 */
	function groupMatches(cell, key, value) {
		if (value === '') {
			return true;
		}

		var groupValue = cell.getAttribute('data-ctp-group-' + key) || '';

		return groupValue === value || (key === 'target' && groupValue === '');
	}

	function applyGroupFinder(container) {
		var active = {};
		container.querySelectorAll('[data-ctp-group-filter].ctp-events__finder-btn--active').forEach(function (button) {
			active[button.getAttribute('data-ctp-group-filter')] = button.getAttribute('data-ctp-group-value') || '';
		});

		var searchInput = container.querySelector('.ctp-events__search-input');
		var query = searchInput ? searchInput.value.trim().toLowerCase() : '';
		var more = container.querySelector('.ctp-posts__load-more');
		var shown = more ? shownCounts.get(container) || postStep(more) : Infinity;
		var matchCount = 0;

		container.querySelectorAll('.ctp-events__cell[data-ctp-group-search]').forEach(function (cell) {
			var matches = (query === '' || (cell.getAttribute('data-ctp-group-search') || '').indexOf(query) !== -1)
				&& Object.keys(active).every(function (key) {
					return groupMatches(cell, key, active[key]);
				});

			if (matches) {
				matchCount += 1;
			}
			cell.hidden = !matches || matchCount > shown;
		});

		var message = container.querySelector('.ctp-events__toolbar-empty');
		if (message) {
			message.hidden = matchCount !== 0;
		}

		if (more) {
			more.hidden = matchCount <= shown;
		}

		return Math.min(matchCount, shown);
	}

	function postStep(button) {
		return parseInt(button.getAttribute('data-ctp-step'), 10) || Infinity;
	}

	function shownCells(container) {
		return Array.prototype.filter.call(container.querySelectorAll('.ctp-events__cell[data-ctp-group-search]'), function (cell) {
			return !cell.hidden;
		});
	}

	function showMorePosts(button) {
		var container = button.closest('.ctp-events');
		if (!container) {
			return;
		}

		var before = shownCells(container);
		shownCounts.set(container, (shownCounts.get(container) || postStep(button)) + postStep(button));
		applyGroupFinder(container);

		var added = shownCells(container).filter(function (cell) {
			return before.indexOf(cell) === -1;
		});
		if (added.length === 0) {
			return;
		}

		// Bleibt der Knopf stehen, bleibt auch der Fokus dort.
		// Ohne Klickziel (click="none") nimmt die Zelle selbst den Fokus.
		if (button.hidden) {
			var trigger = added[0].querySelector('.ctp-events__card-trigger');
			if (!trigger) {
				added[0].setAttribute('tabindex', '-1');
				trigger = added[0];
			}
			trigger.focus({ preventScroll: true });
		}

		var texts = statusTexts(container);
		announce(container, formatCount(added.length === 1 ? texts.moreOne : texts.moreMany, added.length));
	}

	// Blendet die Knoepfe ein, die ohne Skript nichts taeten.
	function setupPostPaging() {
		document.querySelectorAll('.ctp-posts__load-more').forEach(function (button) {
			var container = button.closest('.ctp-events');
			if (container) {
				applyGroupFinder(container);
			}
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', setupPostPaging);
	} else {
		setupPostPaging();
	}

	document.addEventListener('change', function (event) {
		var select = event.target;

		if (!select.classList || !(select.classList.contains('ctp-events__filter') || select.classList.contains('ctp-events__filter-tag'))) {
			return;
		}

		var container = select.closest('.ctp-events');
		if (container && isMonthView(container)) {
			reloadMonth(container);
		} else if (container) {
			applyToolbarState(container);
			refreshFromServer(container);
		}
	});

	/*
	 * Every toolbar question is two-stage. The client-side pass above answers
	 * instantly and without a request (so it still works under full-page
	 * caching) — but it can only ever answer "of what you can already see",
	 * and the DOM holds just the month window the page loaded. So each change
	 * also asks the server the same question against the whole synced horizon
	 * and swaps the answer in.
	 *
	 * This started out as search-only, which left the calendar filter and the
	 * eventfinder's timeframe buttons answering from the loaded window alone:
	 * "Diesen Monat" on a list capped at twelve events showed whichever of the
	 * month's events happened to be among those twelve, and the rest appeared
	 * only after a click on "Weitere Termine laden". They now travel the same
	 * path as the search term — see the endpoint for which combinations come
	 * back complete and which keep a cursor.
	 *
	 * Original markup is stashed on the first such request and restored once
	 * the toolbar is back in its neutral state, so clearing always returns to
	 * the exact paged list the visitor had — including anything they had
	 * already loaded via "Weitere Termine", and that button's own cursor.
	 */
	var searchTimers = new WeakMap();
	var stashedLists = new WeakMap();
	var requestTokens = new WeakMap();
	// Zählt, wie oft die Liste ausgetauscht wurde: Ein Nachladen, das davor
	// begann, gehört zur alten Liste und darf nichts an die neue anhängen.
	var listVersions = new WeakMap();

	function replaceList(container, list, html) {
		list.innerHTML = html;
		listVersions.set(container, (listVersions.get(container) || 0) + 1);
	}


	document.addEventListener('input', function (event) {
		var input = event.target;

		if (!input.classList || !input.classList.contains('ctp-events__search-input')) {
			return;
		}

		var container = input.closest('.ctp-events');
		if (!container) {
			return;
		}

		if (isGroupList(container)) {
			// Eine neue Frage beginnt wieder bei den ersten Treffern.
			shownCounts.delete(container);
			// Erst nach der Tipppause ansagen, sonst redet der Vorleser dazwischen.
			announce(container, countText(container, applyGroupFinder(container)), 500);

			return;
		}

		applyToolbarState(container);

		// Typing fires per keystroke, so this one is debounced; a button or
		// dropdown change is a single deliberate act and goes straight out.
		clearTimeout(searchTimers.get(container));
		searchTimers.set(container, setTimeout(function () {
			refreshFromServer(container);
		}, 300));
	});

	/**
	 * The instance's endpoint configuration, rendered by
	 * EventListRenderer::resultsConfig() onto the toolbar element — whichever
	 * of the two toolbars it is, and whichever controls it happens to contain.
	 * Read by attribute rather than by element so an override is free to put it
	 * elsewhere in the container.
	 */
	function resultsConfig(container) {
		var host = container.querySelector('[data-ctp-toolbar-config]');
		if (!host) {
			return null;
		}

		try {
			var config = JSON.parse(host.getAttribute('data-ctp-toolbar-config') || '{}');

			return config.endpoint ? config : null;
		} catch (error) {
			return null;
		}
	}

	/**
	 * Asks the server the toolbar's current question in full. A neutral toolbar
	 * (no search term worth sending, "Alle", "Jederzeit") asks nothing and puts
	 * the stashed paged list back instead.
	 */
	function refreshFromServer(container) {
		var config = resultsConfig(container);
		var list = container.querySelector('.ctp-events__list');
		// A pending keystroke debounce would only re-ask what is being asked
		// right now — clicking a finder button mid-typing must not cost two
		// requests.
		clearTimeout(searchTimers.get(container));

		if (!config || !list) {
			// Niemand, den man fragen könnte: Der Durchgang im Browser ist die Antwort.
			announceList(container);

			return;
		}

		var searchInput = container.querySelector('.ctp-events__search-input');
		var query = searchInput ? searchInput.value.trim() : '';
		var calendarId = activeCalendarId(container);
		var tagId = activeTagId(container);
		var timeframe = activeTimeframe(container);
		// Below the minimum length the term is not sent at all (the endpoint
		// rejects it), but a calendar or timeframe next to it still is.
		var search = query.length >= (config.min || 2) ? query : '';

		if (search === '' && calendarId === '' && tagId === '' && timeframe === '') {
			restoreStashedList(container, list);

			return;
		}

		if (!stashedLists.has(container)) {
			stashedLists.set(container, {
				html: list.innerHTML,
				paging: pagingState(container),
			});
		}

		var params = new URLSearchParams({
			action: config.action,
			search: search,
			calendar: calendarId || '',
			tag: tagId || '',
			timeframe: timeframe,
			layout: config.layout,
			columns: config.columns,
			click: config.click,
			// Normalized rather than passed through: a page served from a
			// full-page cache can still carry a configuration from before
			// these three were part of it, and an "undefined" in the query
			// string reads as a *set* flag on the other side.
			month_dividers: config.month_dividers ? 1 : 0,
			months: config.months || 0,
			limit: config.limit || 0,
			calendar_name: config.calendar_name === 0 ? 0 : 1,
			calendars: (config.calendars || []).join(','),
			// Die Einschraenkung der Liste per Attribut `tags` (2.3) - fehlt
			// in einer Konfiguration von vor 2.3 und heisst dann „keine".
			tags: (config.tags || []).join(','),
		});

		var token = (requestTokens.get(container) || 0) + 1;
		requestTokens.set(container, token);
		// The instant pass has already run at this point (both callers filter
		// first, then ask), so the message may be showing for a question that
		// is still open — take it back down before the browser paints.
		pendingRequests.set(container, token);
		updateEmptyMessage(container);

		fetch(config.endpoint + '?' + params.toString(), { credentials: 'same-origin' })
			.then(function (response) {
				return response.json();
			})
			.then(function (payload) {
				// The toolbar may have moved on while this was in flight — a
				// stale response must not overwrite a newer state.
				if (requestTokens.get(container) !== token) {
					return;
				}

				clearPending(container, token);

				if (!payload || !payload.success || !payload.data) {
					dropOutlook(list);
					updateEmptyMessage(container);
					announceList(container);

					return;
				}

				replaceList(container, list, payload.data.html);
				updateLiveBadges();
				setResultsMode(container, true);
				// A complete answer (next_page: null) retires the button; a
				// calendar-filtered "Jederzeit" keeps paging, and the cursor it
				// comes back with has to carry the filter into every further
				// click.
				setPagingState(container, {
					page: payload.data.next_page,
					offset: payload.data.next_offset || 0,
					calendar: calendarId || '',
					tag: tagId || '',
				});
				applyToolbarState(container);
				announceList(container);
			})
			.catch(function () {
				// Leave the client-side filtered list in place: it is a valid,
				// if narrower, answer to the same question — including, now
				// that nobody is still looking, an empty one.
				clearPending(container, token);
				dropOutlook(list);
				updateEmptyMessage(container);

				if (requestTokens.get(container) === token) {
					announceList(container);
				}
			});
	}

	/**
	 * Nimmt die Überleitung eines Ausblicks aus der Liste („In diesem Monat
	 * stehen keine Termine mehr an.", siehe partials/timeframe-outlook.php).
	 *
	 * Sie gehört zu genau der Antwort, mit der sie kam. Eine gelungene Antwort
	 * ersetzt sie ohnehin mit `list.innerHTML`; hier geht es um die beiden
	 * Wege, auf denen *keine* Antwort ankommt und die vorige Liste stehen
	 * bleibt — dann stünde der Satz über den Terminen einer Frage, die gar
	 * nicht mehr gestellt ist. Kacheln, die nicht mehr passen, sind dort das
	 * kleinere Übel; ein Satz, der etwas Falsches *behauptet*, ist keins.
	 *
	 * Deshalb erst hier und nicht schon vor der Anfrage: Der Block hält im
	 * Grid über `grid-column: 1 / -1` alle Spalten offen. Nimmt man ihn weg,
	 * solange die Antwort noch unterwegs ist, klappt `auto-fit` die leeren
	 * Spuren ein und die einzelne verbliebene Kachel springt für die Dauer der
	 * Anfrage auf die volle Breite — ein sichtbares Zucken bei jedem Wechsel,
	 * gegen einen Satz, der nur im Fehlerfall überhaupt stehen bleibt.
	 */
	function dropOutlook(list) {
		var outlook = list.querySelector('.ctp-events__outlook');

		if (outlook) {
			outlook.parentNode.removeChild(outlook);
		}
	}

	/**
	 * Clears the in-flight marker, but only if it is still this request's — a
	 * response that lost the race must not report the newer one as settled.
	 */
	function clearPending(container, token) {
		if (pendingRequests.get(container) === token) {
			pendingRequests.delete(container);
		}
	}

	function restoreStashedList(container, list) {
		var stashed = stashedLists.get(container);

		if (stashed) {
			replaceList(container, list, stashed.html);
			updateLiveBadges();
			setPagingState(container, stashed.paging);
			stashedLists.delete(container);
		}
		// Any answer still in flight would land on the restored list — bump the
		// token so it is discarded like any other stale one, and stop waiting
		// on it.
		requestTokens.set(container, (requestTokens.get(container) || 0) + 1);
		pendingRequests.delete(container);
		setResultsMode(container, false);
		applyToolbarState(container);

		// Nur, wenn wirklich eine Liste zurückkam - nicht schon beim ersten
		// getippten Buchstaben.
		if (stashed) {
			announceList(container);
		}
	}

	/**
	 * Marks that the list is showing a server-side answer rather than the paged
	 * window. Purely a styling hook for themes — which of the two is on screen
	 * is otherwise invisible from CSS.
	 */
	function setResultsMode(container, active) {
		container.classList.toggle('ctp-events--searching', active);
	}

	/**
	 * The load-more button's cursor, as the stash needs to remember it: null
	 * when the instance has no button at all (paging off, or a list that fit
	 * into one page).
	 */
	function pagingState(container) {
		var button = container.querySelector('.ctp-events__load-more');
		if (!button) {
			return null;
		}

		var config = readPagingConfig(button);

		return config
			? {
				page: config.page,
				offset: config.offset || 0,
				calendar: config.calendar || '',
				tag: config.tag || '',
				hidden: !!(button.parentElement && button.parentElement.hidden),
			}
			: null;
	}

	/**
	 * Points the load-more button at a new cursor, or retires it when there is
	 * nothing beyond the current list. Hidden rather than removed, so restoring
	 * a stashed list brings the button back with it.
	 */
	function setPagingState(container, state) {
		var button = container.querySelector('.ctp-events__load-more');
		var more = container.querySelector('.ctp-events__more');
		if (!button || !more) {
			return;
		}

		var config = readPagingConfig(button);
		if (!config) {
			return;
		}

		var exhausted = !state || typeof state.page !== 'number';
		more.hidden = exhausted || !!state.hidden;
		if (exhausted) {
			return;
		}

		config.page = state.page;
		config.offset = state.offset || 0;
		config.calendar = state.calendar || '';
		config.tag = state.tag || '';
		button.setAttribute('data-ctp-paging', JSON.stringify(config));
		releaseButton(button);
	}

	/**
	 * Gesperrt wird der Knopf nur mit aria-disabled: `disabled` nähme ihm den
	 * Fokus, und wer mit der Tastatur arbeitet, begänne von vorn.
	 */
	function releaseButton(button) {
		button.removeAttribute('aria-disabled');
		button.removeAttribute('disabled');
		button.removeAttribute('aria-busy');
	}

	function readPagingConfig(button) {
		try {
			return JSON.parse(button.getAttribute('data-ctp-paging') || '{}');
		} catch (error) {
			return null;
		}
	}

	/**
	 * Eventfinder calendar/timeframe buttons (partials/eventfinder.php): each
	 * `.ctp-events__finder-group` is a mutually-exclusive toggle group (native
	 * `<select>` semantics without a `<select>`, so the eventfinder buttons can
	 * carry a label instead of an option), scoped per group so the calendar
	 * group and the timeframe group don't clear each other.
	 */
	document.addEventListener('click', function (event) {
		var button = event.target.closest('.ctp-events__finder-btn');
		if (!button) {
			return;
		}

		var group = button.closest('.ctp-events__finder-group');
		var container = button.closest('.ctp-events');
		if (!group || !container) {
			return;
		}

		group.querySelectorAll('.ctp-events__finder-btn').forEach(function (groupButton) {
			groupButton.classList.remove('ctp-events__finder-btn--active');
			groupButton.setAttribute('aria-pressed', 'false');
		});
		button.classList.add('ctp-events__finder-btn--active');
		button.setAttribute('aria-pressed', 'true');

		if (isGroupList(container)) {
			shownCounts.delete(container);
			announce(container, countText(container, applyGroupFinder(container)));

			return;
		}

		if (isMonthView(container)) {
			reloadMonth(container);

			return;
		}

		applyToolbarState(container);
		refreshFromServer(container);
	});

	/*
	 * Monatsansicht (2.5, partials/event-month-grid.php). Die Hülle trägt ihre
	 * Konfiguration selbst (data-ctp-month-config), auch ohne Werkzeugleiste.
	 * Blättern und Filtern fragen den Endpunkt nach dem ganzen Raster - kein
	 * Vorfiltern im Browser, kein Stash: Der Monat ist klein genug, und eine
	 * zweite Wahrheit im Browser hätte nur Abweichungen gebracht.
	 */
	var MONTH_NARROW = 600;
	var monthTokens = new WeakMap();

	function isMonthView(container) {
		return container.classList.contains('ctp-events--month');
	}

	function monthHost(container) {
		return container.querySelector('[data-ctp-month-host]');
	}

	function monthConfig(host) {
		try {
			var config = JSON.parse(host.getAttribute('data-ctp-month-config') || '');

			return config && typeof config === 'object' ? config : null;
		} catch (error) {
			return null;
		}
	}

	function currentMonth(host, config) {
		return host.getAttribute('data-ctp-month-current') || config.month || '';
	}

	/**
	 * Heute und Vergangen nach der Uhr des Browsers: Eine zwischengespeicherte
	 * Seite kennt nur den Tag, an dem sie gebaut wurde.
	 */
	function markMonthDays(host) {
		var now = new Date();
		var pad = function (number) {
			return (number < 10 ? '0' : '') + number;
		};
		var today = now.getFullYear() + '-' + pad(now.getMonth() + 1) + '-' + pad(now.getDate());

		host.querySelectorAll('td[data-ctp-date]').forEach(function (cell) {
			var date = cell.getAttribute('data-ctp-date');

			cell.classList.toggle('ctp-events__month-cell--today', date === today);
			cell.classList.toggle('ctp-events__month-cell--past', date < today);
		});
	}

	/**
	 * Die Antwort des Endpunkts enthält die admin-ajax-Adresse - die Verweise
	 * zeigen wieder auf diese Seite, mit allen übrigen Parametern.
	 */
	function monthUrl(monthKey) {
		var url = new URL(window.location.href);
		url.searchParams.set('ctp_month', monthKey);

		return url;
	}

	function fixMonthNavLinks(host) {
		host.querySelectorAll('.ctp-events__month-nav a[data-ctp-month]').forEach(function (link) {
			link.setAttribute('href', monthUrl(link.getAttribute('data-ctp-month')).toString());
		});
	}

	function closeMonthDay(host) {
		var panel = host.querySelector('.ctp-events__month-day-panel');
		var selected = host.querySelector('.ctp-events__month-cell--selected');

		if (selected) {
			selected.classList.remove('ctp-events__month-cell--selected');
			var pressed = selected.querySelector('button.ctp-events__month-day');
			if (pressed) {
				pressed.setAttribute('aria-pressed', 'false');
			}
		}

		if (panel) {
			panel.textContent = '';
			panel.hidden = true;
		}
	}

	/**
	 * Füllt den Tagesbereich mit der vollen Darstellung der Einträge der Zelle.
	 * Nur Klone und textContent - nichts aus Attributen wird als HTML gelesen.
	 */
	function openMonthDay(host, cell) {
		var panel = host.querySelector('.ctp-events__month-day-panel');
		var button = cell.querySelector('button.ctp-events__month-day');
		if (!panel || !button) {
			return;
		}

		closeMonthDay(host);

		var title = document.createElement('h4');
		title.className = 'ctp-events__month-day-panel-title';
		title.textContent = button.getAttribute('data-ctp-day-label') || '';
		panel.appendChild(title);

		var entries = cell.querySelectorAll('li.ctp-events__month-entry');
		if (entries.length > 0) {
			var list = document.createElement('ul');
			list.className = 'ctp-events__month-entries';
			entries.forEach(function (entry) {
				list.appendChild(entry.cloneNode(true));
			});
			panel.appendChild(list);
		} else {
			var empty = document.createElement('p');
			empty.textContent = panel.getAttribute('data-ctp-empty') || '';
			panel.appendChild(empty);
		}

		panel.hidden = false;
		cell.classList.add('ctp-events__month-cell--selected');
		button.setAttribute('aria-pressed', 'true');
	}

	/**
	 * Auf schmaler Hülle sind die Einträge nur Punkte - der Tagesbereich trägt
	 * den Inhalt, also steht immer ein Tag offen: heute, sonst der erste mit
	 * Einträgen.
	 */
	function preselectMonthDay(host) {
		if (host.clientWidth >= MONTH_NARROW || host.querySelector('.ctp-events__month-cell--selected')) {
			return;
		}

		var cell = host.querySelector('td.ctp-events__month-cell--today:not(.ctp-events__month-cell--outside)')
			|| host.querySelector('td:not(.ctp-events__month-cell--outside) li.ctp-events__month-entry');

		if (cell && cell.tagName !== 'TD') {
			cell = cell.closest('td');
		}

		if (cell) {
			openMonthDay(host, cell);
		}
	}

	function setupMonthView(container) {
		var host = monthHost(container);

		container.classList.add('ctp-events--js');

		if (host) {
			markMonthDays(host);
			preselectMonthDay(host);
		}
	}

	/**
	 * Holt den Monat samt Raster vom Endpunkt. Schlägt das fehl, geht es mit
	 * dem Verweis (fallbackHref) auf der Seite weiter, sonst bleibt der Stand.
	 */
	function loadMonth(container, monthKey, moveFocus, fallbackHref) {
		var host = monthHost(container);
		var config = host ? monthConfig(host) : null;
		if (!host || !config || !config.endpoint) {
			if (fallbackHref) {
				window.location.href = fallbackHref;
			}

			return;
		}

		var params = new URLSearchParams({
			action: config.action,
			layout: 'month',
			month: monthKey,
			click: config.click,
			calendars: (config.calendars || []).join(','),
			tags: (config.tags || []).join(','),
			calendar: activeCalendarId(container) || '',
			tag: activeTagId(container) || '',
		});

		var token = (monthTokens.get(container) || 0) + 1;
		monthTokens.set(container, token);
		host.setAttribute('aria-busy', 'true');

		var fail = function () {
			if (monthTokens.get(container) !== token) {
				return;
			}

			host.removeAttribute('aria-busy');
			if (fallbackHref) {
				window.location.href = fallbackHref;
			}
		};

		fetch(config.endpoint + '?' + params.toString(), { credentials: 'same-origin' })
			.then(function (response) {
				if (!response.ok) {
					throw new Error('http');
				}

				return response.json();
			})
			.then(function (payload) {
				// Eine veraltete Antwort darf einen neueren Stand nicht überschreiben.
				if (monthTokens.get(container) !== token) {
					return;
				}

				if (!payload || !payload.success || !payload.data) {
					fail();

					return;
				}

				host.innerHTML = payload.data.html;
				host.setAttribute('data-ctp-month-current', payload.data.month);
				host.removeAttribute('aria-busy');
				fixMonthNavLinks(host);
				markMonthDays(host);
				updateLiveBadges();
				preselectMonthDay(host);

				if (fallbackHref) {
					// Nur ein Klick auf die Navigation schreibt die Adresse fort.
					window.history.replaceState(window.history.state, '', monthUrl(payload.data.month).toString());
				}

				if (moveFocus) {
					var title = host.querySelector('.ctp-events__month-title');
					if (title) {
						title.focus();
					}
				} else if (typeof payload.data.count === 'number') {
					// Beim Blättern sagt der Fokus auf dem Monatsnamen genug.
					announce(container, countText(container, payload.data.count));
				}
			})
			.catch(fail);
	}

	function reloadMonth(container) {
		var host = monthHost(container);
		var config = host ? monthConfig(host) : null;

		if (host && config) {
			loadMonth(container, currentMonth(host, config), false);
		}
	}

	document.addEventListener('click', function (event) {
		var link = event.target.closest('.ctp-events__month-nav a[data-ctp-month]');

		if (link) {
			var linkContainer = link.closest('.ctp-events--month');
			if (!linkContainer) {
				return;
			}

			// Wie beim Popup-Auslöser: „in neuem Tab" bleibt dem Browser.
			if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0) {
				return;
			}

			event.preventDefault();
			loadMonth(linkContainer, link.getAttribute('data-ctp-month'), true, link.href);

			return;
		}

		var control = event.target.closest('button.ctp-events__month-day, .ctp-events__month-more');
		var cell = control ? control.closest('td[data-ctp-date]') : null;
		var host = cell ? cell.closest('[data-ctp-month-host]') : null;
		if (!cell || !host) {
			return;
		}

		if (cell.classList.contains('ctp-events__month-cell--selected')) {
			closeMonthDay(host);
		} else {
			openMonthDay(host, cell);
		}
	});

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', function () {
			document.querySelectorAll('.ctp-events--month').forEach(setupMonthView);
		});
	} else {
		document.querySelectorAll('.ctp-events--month').forEach(setupMonthView);
	}

	/**
	 * The remaining click targets inside a .ctp-events container:
	 *
	 * - "Weitere Termine laden" (partials/load-more.php) — see loadNextPage().
	 * - "Popup" click behavior: the detail markup for every card is already in
	 *   the page (see the <template class="ctp-events__detail-template">
	 *   embedded per card by EventListRenderer::withCalendarMeta()/templates),
	 *   so clicking a trigger just clones it into the shared <dialog> and calls
	 *   showModal(), no fetch involved. Der Auslöser ist dabei ein Verweis auf
	 *   die Terminseite und kein Knopf - er trägt `data-ctp-modal`, und erst
	 *   dieser Handler macht aus dem Verweis den Dialog (siehe ClickTrigger).
	 * - Der „Teilen"-Knopf der Detailansicht — siehe shareEvent(). Er steckt in
	 *   demselben Markup und gilt damit im Popup wie auf der eigenen Seite.
	 * - Closing that dialog, via its button or a click on the backdrop.
	 *
	 * All scoped per .ctp-events container (like the filter above) so multiple
	 * shortcode instances on one page don't interfere.
	 */
	document.addEventListener('click', function (event) {
		var morePosts = event.target.closest('.ctp-posts__load-more');

		if (morePosts) {
			showMorePosts(morePosts);

			return;
		}

		var loadMore = event.target.closest('.ctp-events__load-more');

		if (loadMore) {
			loadNextPage(loadMore);

			return;
		}

		var trigger = event.target.closest('.ctp-events__card-trigger');

		if (trigger && trigger.getAttribute('data-ctp-modal') === '1') {
			/*
			 * Der Auslöser ist auch im Popup-Betrieb ein Verweis auf die
			 * Terminseite (siehe Frontend\ClickTrigger) - nur dieser Zweig
			 * macht daraus den Dialog. Modifier-Klicks bleiben dabei dem
			 * Browser überlassen: Cmd/Strg/Shift/Alt heißt „in neuem Tab",
			 * „in neuem Fenster", „Ziel speichern", und das soll die Adresse
			 * öffnen und nicht ein Fenster, das im neuen Tab gar nicht steht.
			 */
			if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0) {
				return;
			}

			event.preventDefault();
			openDetailModal(trigger);

			return;
		}

		var shareButton = event.target.closest('.ctp-events__share-btn');

		if (shareButton) {
			shareEvent(shareButton);

			return;
		}

		var closeButton = event.target.closest('.ctp-events__modal-close');
		if (closeButton) {
			var dialog = closeButton.closest('.ctp-events__modal');
			if (dialog) {
				dialog.close();
			}

			return;
		}

		// A click that lands on the <dialog> element itself (not on any of its
		// children) means the backdrop was clicked — the visible modal box is
		// sized to its content, so the element's own padding box never receives
		// this click, only the ::backdrop pseudo-element outside it does.
		if (event.target.classList && event.target.classList.contains('ctp-events__modal')) {
			event.target.close();
		}
	});

	/**
	 * Fetches the next time window and appends its items to the list. The
	 * button carries the whole instance configuration (calendars, layout,
	 * click behavior, ...) in a JSON data attribute, so the appended markup
	 * is rendered by the same server-side code path as the first page — the
	 * only thing that changes between clicks is the page index, which gets
	 * written back into the attribute from the server's response rather than
	 * counted up here (the server may skip over months without any events).
	 */
	function loadNextPage(button) {
		var container = button.closest('.ctp-events');
		var list = container ? container.querySelector('.ctp-events__list') : null;
		var config = readPagingConfig(button);

		if (!list || !config || typeof config.page !== 'number'
			|| button.getAttribute('aria-disabled') === 'true') {
			return;
		}

		var errorMessage = container.querySelector('.ctp-events__more-error');
		if (errorMessage) {
			errorMessage.hidden = true;
		}

		button.setAttribute('aria-disabled', 'true');
		button.setAttribute('aria-busy', 'true');

		// Nach einem Austausch hat setPagingState() den Knopf schon neu gestellt,
		// und ein weiteres Nachladen kann ihn bereits wieder sperren - eine
		// überholte Antwort fasst ihn deshalb nicht an.
		var listVersion = listVersions.get(container);
		var outdated = function () {
			return listVersions.get(container) !== listVersion;
		};

		// The month the list currently ends in, so the server can continue the
		// divider sequence instead of repeating a heading — matters when a
		// "limit" cap splits a single month across two steps.
		var dividers = list.querySelectorAll('.ctp-events__month-divider');
		var lastMonth = dividers.length ? dividers[dividers.length - 1].getAttribute('data-ctp-month') : '';

		var params = new URLSearchParams({
			action: config.action,
			page: config.page,
			offset: config.offset || 0,
			layout: config.layout,
			columns: config.columns,
			click: config.click,
			month_dividers: config.month_dividers,
			months: config.months,
			limit: config.limit,
			calendar_name: config.calendar_name === 0 ? 0 : 1,
			calendars: (config.calendars || []).join(','),
			// Written into the config by refreshFromServer() when a calendar
			// filter is active: without it the next page would come back
			// unfiltered and append events the visitor has filtered away.
			calendar: config.calendar || '',
			// Ebenso der gewaehlte Tag (2.3) und die Einschraenkung der Liste.
			tag: config.tag || '',
			tags: (config.tags || []).join(','),
			last_month: lastMonth || '',
		});

		fetch(config.endpoint + '?' + params.toString(), { credentials: 'same-origin' })
			.then(function (response) {
				if (!response.ok) {
					throw new Error('HTTP ' + response.status);
				}

				return response.json();
			})
			.then(function (payload) {
				if (outdated()) {
					return;
				}

				if (!payload || !payload.success || !payload.data) {
					throw new Error('unexpected response');
				}

				// Vor allen Änderungen merken: Der Knopf kann gleich verschwinden.
				var hadFocus = document.activeElement === button;
				var previousCount = list.querySelectorAll('[data-ctp-calendar]').length;

				list.insertAdjacentHTML('beforeend', payload.data.html);
				// Wie applyToolbarState() unten: Was gerade dazugekommen ist,
				// muss dieselbe Behandlung bekommen wie das, was schon stand -
				// sonst bliebe ein laufender Termin bis zum nächsten Takt
				// ungekennzeichnet.
				updateLiveBadges();

				// A null next_page means the server found nothing beyond this
				// window — the button has done its job and would otherwise sit
				// there as a control that can only ever no-op. setPagingState()
				// hides it rather than removing it, so a later filter change
				// that *does* have further pages can put it back to work.
				setPagingState(container, {
					page: payload.data.next_page,
					offset: payload.data.next_offset || 0,
					calendar: config.calendar || '',
					tag: config.tag || '',
				});

				// An active filter or search must apply to the freshly
				// appended items too, not just to what was there on load.
				applyToolbarState(container);

				var added = Array.prototype.slice.call(list.querySelectorAll('[data-ctp-calendar]'), previousCount)
					.filter(function (item) {
						return !item.hidden;
					});

				if (hadFocus) {
					focusAfterPaging(container, button, added);
				}

				var texts = statusTexts(container);
				if (added.length > 0) {
					announce(container, formatCount(added.length === 1 ? texts.moreOne : texts.moreMany, added.length));
				}
			})
			.catch(function () {
				if (outdated()) {
					return;
				}

				releaseButton(button);

				if (errorMessage) {
					errorMessage.hidden = false;
				}
			});
	}

	/**
	 * Nach dem Nachladen geht der Fokus auf den ersten neuen Termin. Hat der
	 * Filter alle neuen verborgen und der Knopf ist weg, auf den letzten
	 * sichtbaren; bleibt der Knopf stehen, bleibt auch der Fokus dort.
	 */
	function focusAfterPaging(container, button, added) {
		var target = added[0];

		if (!target) {
			var more = button.closest('.ctp-events__more');
			if (!more || !more.hidden) {
				return;
			}

			target = visibleItems(container).pop();
			if (!target) {
				return;
			}
		}

		var trigger = target.querySelector('.ctp-events__card-trigger');

		if (!trigger) {
			// Ohne Verweis (click="none") die Einheit selbst.
			target.setAttribute('tabindex', '-1');
			trigger = target;
		}

		trigger.focus({ preventScroll: true });
	}

	/*
	 * Ein Lazyload-Plugin (WP Rocket & Co.) ersetzt beim Ausliefern das src
	 * jedes <img> durch einen Platzhalter und merkt sich die echte Adresse in
	 * data-src/data-lazy-src. Die Bilder im <template> jeder Kachel erwischt es
	 * dabei mit - seinen Beobachter bekommt dieser Klon hier aber nie zu sehen,
	 * das Popup blieb deshalb ohne Bild (auf der Live-Seite blieb ein 0x1 Pixel
	 * grosses Platzhalter-SVG stehen). Beim Klonen also selbst zuruecksetzen,
	 * unabhaengig davon, ob das Plugin die Ausnahme-Kennzeichen im Markup
	 * beachtet hat (siehe partials/event-detail-content.php).
	 */
	function restoreLazyImages(fragment) {
		var images = fragment.querySelectorAll('img');

		Array.prototype.forEach.call(images, function (img) {
			var src = img.getAttribute('data-src') || img.getAttribute('data-lazy-src');
			var srcset = img.getAttribute('data-srcset') || img.getAttribute('data-lazy-srcset');

			if (src) {
				img.setAttribute('src', src);
			}

			if (srcset) {
				img.setAttribute('srcset', srcset);
			}

			img.classList.remove('lazy', 'lazyload', 'lazyloading');
		});
	}

	var dialogTitleCounter = 0;

	/**
	 * Benennt den Dialog nach dem Titel im eingesetzten Inhalt, sonst sagt ein
	 * Vorleseprogramm nur „Dialog". Ohne Titel kein Name - auch keiner vom
	 * vorigen Öffnen.
	 */
	function nameDialog(dialog, body) {
		var title = body.querySelector('.ctp-events__detail-title');

		if (!title) {
			dialog.removeAttribute('aria-labelledby');

			return;
		}

		if (!title.id) {
			dialogTitleCounter += 1;
			title.id = 'ctp-dialog-title-' + dialogTitleCounter;
		}

		dialog.setAttribute('aria-labelledby', title.id);
	}

	function openDetailModal(trigger) {
		var unit = trigger.closest('.ctp-events__item, .ctp-events__cell, .ctp-events__hero, .ctp-events__month-entry');
		var container = trigger.closest('.ctp-events');
		if (!unit || !container) {
			return;
		}

		var template = unit.querySelector('template.ctp-events__detail-template');
		var dialog = container.querySelector('.ctp-events__modal');
		var body = dialog ? dialog.querySelector('.ctp-events__modal-body') : null;
		if (!template || !dialog || !body) {
			return;
		}

		body.innerHTML = '';

		var content = template.content.cloneNode(true);
		restoreLazyImages(content);
		body.appendChild(content);
		nameDialog(dialog, body);
		// Im <template> ist die Pille außerhalb des Dokuments und wird von
		// updateLiveBadges() nicht erfasst - erst der Klon hier ist erreichbar,
		// und er muss stimmen, bevor der Dialog aufgeht.
		updateLiveBadges();

		// Hat die Seite einen Rollbalken mit Breite, haelt das Stylesheet seinen
		// Platz frei. Nur messbar, solange noch kein Popup sie festhaelt.
		if (!document.querySelector('.ctp-events__modal[open]')) {
			document.documentElement.classList.toggle(
				'ctp-page-scrolls',
				window.innerWidth > document.documentElement.clientWidth
			);
		}

		dialog.showModal();
	}

	/*
	 * Der „Teilen"-Knopf (partials/event-detail-element.php, Fall 'share').
	 *
	 * Zwei Wege, und der erste ist der, den das Gerät selbst mitbringt:
	 * navigator.share() öffnet auf einem Telefon das Teilen-Menü des
	 * Betriebssystems - WhatsApp, Signal, Mail, alles, was dort ohnehin
	 * installiert ist. Damit braucht es keine eigene Liste von Netzwerken, die
	 * gepflegt werden müsste, und es wird nichts an einen Dritten gemeldet,
	 * solange niemand den Knopf drückt.
	 *
	 * Wo es die Schnittstelle nicht gibt (Desktop-Firefox und alles ohne
	 * HTTPS), wird die Adresse in die Zwischenablage gelegt. Bewusst kein
	 * document.execCommand('copy') als dritte Stufe - dieselbe Entscheidung wie
	 * beim „Kopieren"-Knopf im Tab „Einbinden".
	 *
	 * Bleibt auch das aus, wird die Adresse angezeigt, statt dass der Knopf
	 * nichts tut: Zum Markieren und Kopieren von Hand reicht das, und ein
	 * Bedienelement ohne jede Wirkung ist im Frontend schlimmer als im Backend.
	 */
	var shareTimers = new WeakMap();

	function shareEvent(button) {
		var url = button.getAttribute('data-ctp-share-url') || '';
		var title = button.getAttribute('data-ctp-share-title') || '';

		if (url === '') {
			return;
		}

		if (navigator.share) {
			navigator.share({ title: title, url: url }).catch(function (error) {
				// Der Abbruch durch den Nutzer ist kein Fehlschlag - dann
				// stattdessen zu kopieren wäre genau das, was er gerade nicht
				// wollte. Jeder andere Fehler heißt: Der Weg stand nur auf dem
				// Papier zur Verfügung.
				if (error && error.name === 'AbortError') {
					return;
				}

				copyShareUrl(button, url);
			});

			return;
		}

		copyShareUrl(button, url);
	}

	function copyShareUrl(button, url) {
		var done = button.getAttribute('data-ctp-share-done') || '';

		if (navigator.clipboard && navigator.clipboard.writeText) {
			navigator.clipboard.writeText(url).then(function () {
				showShareFeedback(button, done);
			}).catch(function () {
				showShareFeedback(button, url);
			});

			return;
		}

		showShareFeedback(button, url);
	}

	/**
	 * Schreibt die Rückmeldung neben den Knopf und nimmt sie nach ein paar
	 * Sekunden wieder weg. Das Ziel trägt `role="status"`, die Meldung wird
	 * also auch vorgelesen - ohne sie hätte der Klick am Rechner überhaupt
	 * keine wahrnehmbare Wirkung.
	 */
	function showShareFeedback(button, text) {
		var wrapper = button.closest('.ctp-events__share');
		var feedback = wrapper ? wrapper.querySelector('.ctp-events__share-feedback') : null;

		if (!feedback) {
			return;
		}

		feedback.textContent = text;

		clearTimeout(shareTimers.get(feedback));
		shareTimers.set(feedback, setTimeout(function () {
			feedback.textContent = '';
		}, 4000));
	}

	/*
	 * Blaetterknopf und Randverlauf der Knopfleisten (partials/eventfinder.php).
	 *
	 * Auf schmalen Schirmen liegen Themen und Zeitraeume in je einer
	 * einzeiligen Leiste, die seitlich geschoben wird - zwoelf Knoepfe brachen
	 * dort sonst auf sechs Zeilen und der Eventfinder war 65 % des Bildschirms
	 * hoch, bevor ein Termin zu sehen war.
	 *
	 * Dass sich die Reihe schieben laesst, sagt der Verlauf am rechten Rand; er
	 * steht in CSS und damit auch ohne Skript. Der Knopf kommt hier dazu: Er ist
	 * der Weg nach rechts fuer alle, die nicht wischen (Maus, Tastatur), und
	 * steht im Markup mit `hidden` - ohne JavaScript waere er ein Bedienelement,
	 * das nichts tut, und das ist schlimmer als keines.
	 */
	/**
	 * Wie viele Zeilen eine Knopfreihe belegt, und wie viele Knoepfe in der
	 * letzten stehen. Beides ist nur nach dem Layout zu beantworten - deshalb
	 * entscheidet das hier und nicht eine Medienabfrage.
	 */
	/*
	 * Wie viele Knoepfe die letzte Zeile mindestens tragen soll, bevor das
	 * Verengen aufhoert. Zwei waren die erste Fassung und sahen immer noch
	 * angehaengt aus; drei lesen sich als angefangene Zeile (Nutzerentscheidung
	 * 2026-09-02).
	 */
	var ZIEL_LETZTE_ZEILE = 3;

	function finderRows(group) {
		var tops = [];

		Array.prototype.forEach.call(group.querySelectorAll('.ctp-events__finder-btn'), function (button) {
			var top = Math.round(button.getBoundingClientRect().top);

			if (tops.indexOf(top) === -1) {
				tops.push(top);
			}
		});

		return tops;
	}

	function finderLastRowCount(group) {
		var buttons = Array.prototype.slice.call(group.querySelectorAll('.ctp-events__finder-btn'));

		if (buttons.length === 0) {
			return 0;
		}

		var lastTop = Math.round(buttons[buttons.length - 1].getBoundingClientRect().top);

		return buttons.filter(function (button) {
			return Math.round(button.getBoundingClientRect().top) === lastTop;
		}).length;
	}

	/*
	 * Entscheidet je Leiste zwischen Umbruch und Schiebemodus - und raeumt im
	 * Umbruch die haesslichste Variante weg.
	 *
	 * Ab drei Zeilen wird geschoben. Eine feste Fensterbreite als Schwelle ging
	 * daran vorbei: Mit vier Kategorien bricht auf einem Handy gar nichts um,
	 * mit zwanzig auf einem breiten Schirm sehr wohl. Gemessen wird deshalb das
	 * Ergebnis, nicht seine Ursache.
	 *
	 * Bleiben es zwei Zeilen und in der zweiten steht ein *einzelner* Knopf,
	 * wird die Reihe schrittweise schmaler gemacht, bis mindestens zwei
	 * nebeneinander stehen. Ein einzelner Knopf unter einer vollen Zeile sieht
	 * angehaengt aus (Nutzerbefund 2026-09-02); zwei oder drei lesen sich als
	 * angefangene Zeile. Die Untergrenze von 70 % verhindert, dass aus dem
	 * Aufraeumen eine schmale Saeule wird, und entstuende dabei eine dritte
	 * Zeile, wird der letzte Schritt zurueckgenommen.
	 */
	function layoutFinderStrips() {
		var strips = document.querySelectorAll('.ctp-events__finder-strip');

		Array.prototype.forEach.call(strips, function (strip) {
			var group = strip.querySelector('.ctp-events__finder-group');

			if (!group) {
				return;
			}

			// Ab hier zaehlt die Messung: Die Vorgabe aus dem HTML fuer schmale
			// Schirme (`--many`, siehe FinderStrip) tritt zurueck.
			strip.classList.add('ctp-events__finder-strip--measured');

			// Erst in den Umbruch zuruecksetzen, sonst misst der naechste Lauf
			// den Schiebemodus des vorigen (dort gibt es immer genau eine Zeile).
			strip.classList.remove('ctp-events__finder-strip--scroll');
			group.style.maxWidth = '';

			// Reihen, die immer einzeilig bleiben sollen, stellen keine Frage -
			// sie schieben grundsaetzlich (siehe partials/eventfinder.php).
			if (strip.classList.contains('ctp-events__finder-strip--nowrap')) {
				strip.classList.add('ctp-events__finder-strip--scroll');

				return;
			}

			if (finderRows(group).length >= 3) {
				strip.classList.add('ctp-events__finder-strip--scroll');

				return;
			}

			if (finderRows(group).length !== 2 || finderLastRowCount(group) >= ZIEL_LETZTE_ZEILE) {
				return;
			}

			// Das beste Zwischenergebnis mitfuehren: Wird das Ziel nie erreicht,
			// ist eine letzte Zeile mit zwei Knoepfen immer noch besser als eine
			// mit einem - nur die volle Breite zurueckzunehmen waere Aufgeben.
			var bestesMass = '';
			var bestesErgebnis = finderLastRowCount(group);

			for (var prozent = 96; prozent >= 70; prozent -= 4) {
				group.style.maxWidth = prozent + '%';

				if (finderRows(group).length > 2) {
					break;
				}

				var letzte = finderLastRowCount(group);

				if (letzte >= ZIEL_LETZTE_ZEILE) {
					return;
				}

				if (letzte > bestesErgebnis) {
					bestesErgebnis = letzte;
					bestesMass = prozent + '%';
				}
			}

			group.style.maxWidth = bestesMass;
		});
	}

	function updateFinderScrollButtons() {
		var strips = document.querySelectorAll('.ctp-events__finder-strip');


		Array.prototype.forEach.call(strips, function (strip) {
			var group = strip.querySelector('.ctp-events__finder-group');
			var next = strip.querySelector('.ctp-events__finder-scroll--next');
			var prev = strip.querySelector('.ctp-events__finder-scroll--prev');

			if (!group || !next || !prev) {
				return;
			}

			/*
			 * Der Lauscher haengt direkt an der Leiste und wird einmal gesetzt.
			 * Zuerst stand er delegiert am Dokument in der Erfassungsphase -
			 * fuer scroll, das nicht aufsteigt, ist das der uebliche Weg und
			 * waere auch richtig gewesen. Direkt am Element ist es schlicht
			 * kuerzer und braucht die Erklaerung nicht.
			 */
			if (!group.dataset.ctpScrollWatched) {
				group.dataset.ctpScrollWatched = '1';
				group.addEventListener('scroll', updateFinderScrollButtons, { passive: true });
			}

			// Ein Pixel Toleranz: Bei gebrochenen Breiten liegt scrollLeft an
			// den Anschlaegen regelmaessig knapp daneben, und ein Knopf bliebe
			// sonst dort stehen, wo es nicht weitergeht.
			var amEnde = group.scrollWidth - group.clientWidth - group.scrollLeft <= 1;
			var amAnfang = group.scrollLeft <= 1;

			next.hidden = amEnde;
			prev.hidden = amAnfang;

			// Dieselben Zustaende steuern die Verlaeufe an den Raendern. Die
			// stehen in CSS und damit auch ohne Skript - hier werden sie nur
			// dort weggenommen, wo wirklich nichts mehr kommt.
			strip.classList.toggle('ctp-events__finder-strip--end', amEnde);
			strip.classList.toggle('ctp-events__finder-strip--start', amAnfang);
		});
	}

	document.addEventListener('click', function (event) {
		var button = event.target.closest('.ctp-events__finder-scroll');

		if (!button) {
			return;
		}

		var group = button.parentElement.querySelector('.ctp-events__finder-group');

		if (!group) {
			return;
		}

		// Vier Fuenftel statt der vollen Breite, damit der zuletzt sichtbare
		// Knopf nach dem Blaettern noch angeschnitten stehen bleibt - so bleibt
		// erkennbar, dass man sich innerhalb einer Leiste bewegt hat.
		var weite = Math.round(group.clientWidth * 0.8);

		if (button.classList.contains('ctp-events__finder-scroll--prev')) {
			weite = -weite;
		}

		var ruhig = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

		group.scrollBy({ left: weite, behavior: ruhig ? 'auto' : 'smooth' });
	});

	window.addEventListener('resize', function () {
		layoutFinderStrips();
		updateFinderScrollButtons();
	});

	/*
	 * Dreimal gerechnet, und das ist kein Uebermass: Beim ersten Lauf steht das
	 * Skript im Fuss und die Schrift des Themes ist noch nicht geladen - die
	 * Knoepfe sind dann schmaler als spaeter, die Leiste laeuft noch nicht ueber,
	 * und der Blaetterknopf bliebe fuer immer verborgen, weil kein Ereignis
	 * mehr kommt. Genau so ist es beim Nachmessen aufgefallen.
	 */
	function refreshFinderLayout() {
		layoutFinderStrips();
		updateFinderScrollButtons();
	}

	/*
	 * Beobachtet die Breite der Leisten selbst statt nur die des Fensters. Der
	 * Eventfinder steht nicht immer ueber die volle Seite: In einer Spalte, in
	 * einem Seitenbaukasten-Raster oder neben einer ein- und ausklappbaren
	 * Seitenleiste aendert sich seine Breite, ohne dass das Fenster sich
	 * bewegt - `resize` bliebe dann aus, und die Reihe behielte eine
	 * Aufteilung, die zu ihrer alten Breite gehoerte.
	 *
	 * Der Beobachter meldet auch die Aenderung, die die Routine selbst
	 * ausloest (sie setzt max-width). Deshalb der Wachhund: Waehrend die
	 * Routine laeuft, wird ihre eigene Rueckmeldung verworfen - sonst riefen
	 * sich die beiden gegenseitig endlos auf.
	 */
	var layoutLaeuft = false;

	function beobachteLeisten() {
		if (typeof ResizeObserver !== 'function') {
			return;
		}

		var beobachter = new ResizeObserver(function () {
			if (layoutLaeuft) {
				return;
			}

			layoutLaeuft = true;
			refreshFinderLayout();
			// Erst im naechsten Durchlauf freigeben, damit die eigenen
			// Aenderungen dieser Runde nicht als neue Anlaesse zurueckkommen.
			setTimeout(function () {
				layoutLaeuft = false;
			}, 0);
		});

		Array.prototype.forEach.call(document.querySelectorAll('.ctp-events__finder-strip'), function (strip) {
			beobachter.observe(strip);
		});
	}

	refreshFinderLayout();
	beobachteLeisten();
	window.addEventListener('load', refreshFinderLayout);

	if (document.fonts && document.fonts.ready) {
		document.fonts.ready.then(refreshFinderLayout);
	}

	/*
	 * Die Auswahl hinter „Importieren" (siehe .ctp-events__import in
	 * frontend.css) schliesst sich, wenn man danebenklickt oder Escape
	 * drueckt.
	 *
	 * Ausdruecklich eine Zugabe und keine Voraussetzung: Das Auf- und Zuklappen
	 * selbst macht der Browser, weil es ein <details> ist, und die beiden
	 * Verweise darin sind gewoehnliche <a download>. Ohne dieses Skript bleibt
	 * alles bedienbar - man schliesst die Karte dann ueber denselben Knopf, mit
	 * dem man sie geoeffnet hat. Genau darum steht die Bedienlogik nicht hier,
	 * sondern im Markup.
	 *
	 * Wichtig ist es trotzdem: Die Karte schwebt seit dem Umbau ueber dem
	 * Inhalt. Eine schwebende Flaeche, die nur an einer einzigen Stelle wieder
	 * wegzubekommen ist, steht schnell im Weg.
	 */
	function schliesseImportKarten(ausser) {
		Array.prototype.forEach.call(document.querySelectorAll('.ctp-events__import[open]'), function (karte) {
			if (karte !== ausser) {
				karte.open = false;
			}
		});
	}

	document.addEventListener('click', function (event) {
		// Der Klick *in* die eigene Karte darf sie nicht schliessen - sonst
		// waere der Verweis darin nicht zu treffen.
		schliesseImportKarten(event.target.closest('.ctp-events__import'));
	});

	/*
	 * Escape, und hier steckt eine Falle, in die ich zuerst hineingelaufen bin.
	 *
	 * Der erste Anlauf fing die Taste im keydown ab und rief stopPropagation()
	 * mit der Begruendung, das halte „den Escape-Handler des Dialogs" auf. Den
	 * gibt es gar nicht: Ein modales <dialog> schliesst der *Browser*, nicht
	 * dieses Skript. Escape ist dort eine Schliessanforderung, und die laesst
	 * sich weder durch stopPropagation noch durch preventDefault auf dem
	 * keydown abwenden - allein durch preventDefault auf dem `cancel`-Ereignis,
	 * das der Browser vorher am Dialog ausloest. Der erste Bau haette also im
	 * Popup beides auf einmal geschlossen: die Karte und den Termin dahinter.
	 *
	 * Deshalb zwei Wege, streng getrennt nach Ort:
	 *   im Dialog       -> `cancel`, wo sich das Schliessen verhindern laesst
	 *   auf der Seite   -> keydown, wo es keinen Dialog gibt, den man stoeren
	 *                      koennte
	 */
	function schliesseKarteMitFokus(karte) {
		var knopf = karte.querySelector('summary');

		karte.open = false;

		if (knopf) {
			// Der Fokus stand in der Karte, die es gleich nicht mehr gibt.
			knopf.focus();
		}
	}

	/*
	 * Das Kennzeichen „läuft gerade" (siehe Frontend\LiveBadge).
	 *
	 * Die Entscheidung fällt hier und nicht in PHP, weil sie eine Uhr braucht,
	 * die weitergeht: Die Ausgabe der Shortcodes liegt in jedem
	 * Caching-Plugin als fertiges HTML und wird Stunden später unverändert
	 * erneut ausgeliefert. Serverseitig gesetzt wäre das Kennzeichen genau so
	 * lange richtig, wie der Seiten-Cache jung ist.
	 *
	 * PHP gibt deshalb jede Pille verborgen aus und schreibt Anfang und Ende
	 * als ISO-8601-Zeitpunkte samt Zeitzonen-Versatz daneben; hier fällt nur
	 * noch `hidden` weg oder wieder an. Kommt dieses Skript nicht an, bleibt
	 * es bei „verborgen" - eine Kachel ohne Kennzeichen ist unauffällig, eine
	 * mit einem falschen nicht.
	 */
	var LIVE_INTERVAL_MS = 30000;

	function updateLiveBadges() {
		var badges = document.querySelectorAll('.ctp-events__badge--live[data-ctp-live-start]');
		var now = Date.now();

		Array.prototype.forEach.call(badges, function (badge) {
			var start = Date.parse(badge.getAttribute('data-ctp-live-start'));
			var end = Date.parse(badge.getAttribute('data-ctp-live-end'));

			// Ein unlesbarer Zeitpunkt ergibt NaN, und jeder Vergleich damit
			// ist falsch - die Pille bleibt dann verborgen, was die richtige
			// Richtung ist.
			badge.hidden = !(now >= start && now <= end);
		});
	}

	/*
	 * Der Takt ist bewusst grob: Eine Minute daneben fällt an einem Termin,
	 * der eine Stunde läuft, niemandem auf, und ein Sekundentakt wäre ein
	 * Timer, der auf jedem Telefon mit offener Seite mitläuft.
	 *
	 * Der zweite Aufhänger ist der wichtigere: Ein Browser drosselt Timer in
	 * Tabs im Hintergrund bis zum Stillstand. Wer eine Seite morgens öffnet
	 * und mittags zurückkehrt, bekommt den Stand von morgens - `visibilitychange`
	 * holt ihn beim Zurückkommen nach, bevor das Fenster gezeichnet wird.
	 */
	if (document.readyState === 'loading') {
		// Das Skript laeuft normalerweise im Footer, die Kacheln stehen dann
		// schon. Der Zweig gilt einer Einbindung im Kopf - etwa durch ein
		// Optimierungs-Plugin, das Skripte umhaengt.
		document.addEventListener('DOMContentLoaded', updateLiveBadges);
	} else {
		updateLiveBadges();
	}

	setInterval(updateLiveBadges, LIVE_INTERVAL_MS);
	document.addEventListener('visibilitychange', function () {
		if (!document.hidden) {
			updateLiveBadges();
		}
	});

	document.addEventListener('keydown', function (event) {
		if (event.key !== 'Escape') {
			return;
		}

		var offen = document.querySelector('.ctp-events__import[open]');

		if (!offen || offen.closest('dialog')) {
			// Ohne offene Karte ist nichts zu tun; steckt sie in einem Dialog,
			// uebernimmt der cancel-Handler unten.
			return;
		}

		schliesseKarteMitFokus(offen);
	});

	/*
	 * `cancel` steigt nicht auf, deshalb im Erfassungslauf: So erreicht es
	 * dieser Zuhoerer am document trotzdem, waehrend es zum Dialog hinabgeht.
	 */
	document.addEventListener('cancel', function (event) {
		var dialog = event.target;
		var offen = dialog && dialog.querySelector
			? dialog.querySelector('.ctp-events__import[open]')
			: null;

		if (!offen) {
			// Keine Karte offen - Escape schliesst den Termin, wie immer.
			return;
		}

		// Erst die Karte, der Termin bleibt stehen. Ein zweites Escape
		// schliesst ihn dann, weil dieser Zweig dann nicht mehr greift.
		event.preventDefault();
		schliesseKarteMitFokus(offen);
	}, true);
})();

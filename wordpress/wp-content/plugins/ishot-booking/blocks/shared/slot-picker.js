/**
 * The month calendar and start times of the booking flow and of "Choose a new time"
 * (src/components/SlotPicker.jsx). Two parts:
 *
 *   slotPicker()        what is shown and asked, without a page
 *   attachSlotPicker()  the same, drawn into the markup of Frontend\SlotPicker::markup()
 *
 * Open days, free times and the first and last month are the API's answers: no booking rule here. They are advisory;
 * the server checks again when the booking is sent. All dates are the studio's, as text, never the visitor's.
 *
 * The page is changed directly on the elements: no directive reads this state, so nothing re-renders over it.
 */
import { dateLong, dateShort, monthName, request, time as clock } from './settings.js';
import { monthCells, moveDay } from './calendar.js';
import { announce, moveFocus } from './focus.js';

/** The API's allowance for reading is shared by days and times, so a month is not asked for twice within this time. */
const KEEP_MONTH = 60000;
/** A quick answer needs no "Loading". */
const SLOW_AFTER = 400;

const monthOf = ( iso ) => iso.slice( 0, 7 );
const nextMonth = ( month, step ) => monthOf( moveDay( `${ month }-01`, step < 0 ? 'PageUp' : 'PageDown' ) );

/**
 * The day a key leads to: the next open one in its direction. Beyond the month's last open day it is a day of the next
 * month, whose open days are not known here.
 *
 * @return {string} '' for a key that is not the calendar's.
 */
function target( from, key, open ) {
	if ( 'PageUp' === key || 'PageDown' === key ) {
		return moveDay( from, key );
	}
	let day = moveDay( from, key );
	if ( 'Home' === key || 'End' === key ) {
		while ( day !== from && ! open.includes( day ) ) {
			day = moveDay( day, 'Home' === key ? 'ArrowRight' : 'ArrowLeft' );
		}
		return day;
	}
	if ( day === from ) {
		return '';
	}
	while ( monthOf( day ) === monthOf( from ) && ! open.includes( day ) ) {
		day = moveDay( day, key );
	}
	return day;
}

/**
 * @typedef {Object} SlotState
 * @property {string}   month  'YYYY-MM', the month shown.
 * @property {string}   first  The first and last month there is; '' until the first answer.
 * @property {string}   last
 * @property {string[]} open   Its open days, 'YYYY-MM-DD'.
 * @property {string}   cursor The day that is the calendar's tab stop; '' when there is none.
 * @property {'idle'|'loading'|'ready'|'error'} monthStatus
 * @property {string}   date   The chosen day; '' for none. Kept when its times fail to load.
 * @property {string[]} times  Its free times, 'HH:MM'.
 * @property {string}   time   The chosen time; '' for none.
 * @property {'idle'|'loading'|'ready'|'empty'|'error'} status Of the times. `idle`: no day chosen, or not asked yet.
 * @property {string}   message, monthMessage The server's sentence for an error; may be ''.
 * @property {boolean}  slow, monthSlow Loading for longer than 400 ms.
 * @property {boolean}  retry, monthRetry Loading again after an error.
 */

/**
 * @param {Object} options
 * @param {number} [options.serviceId] The service's id; or setService() later.
 * @param {string} [options.exclude]   The client's current start when rescheduling (`start` of the booking): never offered.
 * @param {string} options.month       The month to begin with, 'YYYY-MM'.
 * @param {function(SlotState): void} [options.onChange] After every change of the state.
 */
export function slotPicker( { serviceId = 0, exclude = '', month, onChange = () => {} } ) {
	const own = { date: ( exclude ?? '' ).slice( 0, 10 ), time: clock( exclude ) };
	const state = {
		month, first: '', last: '', open: [], cursor: '', monthStatus: 'idle', monthMessage: '', monthSlow: false, monthRetry: false,
		date: '', times: [], time: '', status: 'idle', message: '', slow: false, retry: false,
	};
	/** 'YYYY-MM' => { at, answer (a promise), data (once it is there) } of the current service. */
	const months = new Map();
	/** Counts the requests of each list: an answer to any but the last one is ignored. */
	let monthTurn = 0;
	let timesTurn = 0;
	let timesRequest = null;
	/** Until the first month is there. */
	let opening = true;

	const set = ( changes ) => {
		Object.assign( state, changes );
		onChange( state );
	};

	function askMonth( name ) {
		const kept = months.get( name );
		if ( kept && Date.now() - kept.at < KEEP_MONTH ) {
			return kept;
		}
		const entry = { at: Date.now() };
		entry.answer = request( `/availability/month?service=${ serviceId }&month=${ name }` ).then( ( { kind, data, message } ) => {
			if ( 'ok' === kind && Array.isArray( data.open ) ) {
				entry.data = data;
			} else if ( months.get( name ) === entry ) {
				months.delete( name );
			}
			return { data: entry.data, message };
		} );
		months.set( name, entry );
		return entry;
	}

	/**
	 * Shows the days of state.month.
	 *
	 * @param {number}  direction -1 when the cursor should rest on an open day before it rather than after it.
	 * @param {boolean} again     "Try again".
	 */
	async function loadMonth( direction = 1, again = false ) {
		const turn = ++monthTurn;
		const entry = askMonth( state.month );
		if ( entry.data ) {
			showDays( entry.data, direction );
			return;
		}
		set( { open: [], monthStatus: 'loading', monthSlow: false, monthRetry: again } );
		const timer = setTimeout( () => turn === monthTurn && set( { monthSlow: true } ), SLOW_AFTER );
		const { data, message } = await entry.answer;
		clearTimeout( timer );
		if ( turn !== monthTurn ) {
			return;
		}
		if ( data ) {
			showDays( data, direction );
		} else {
			set( { monthStatus: 'error', monthMessage: message, monthSlow: false, monthRetry: false } );
		}
	}

	function showDays( { open, first_month: first, last_month: last }, direction ) {
		if ( first <= last && ( state.month < first || state.month > last ) ) {
			// A page left open since last month, say.
			state.month = state.month < first ? first : last;
			loadMonth();
			return;
		}
		if ( opening && ! open.length && ! state.date && state.month < last ) {
			// The end of a month: the prototype, too, opens on the month of the first day there is.
			opening = false;
			state.month = nextMonth( state.month, 1 );
			loadMonth();
			return;
		}
		opening = false;
		set( { first, last, open, cursor: nearest( open, direction ), monthStatus: 'ready', monthMessage: '', monthSlow: false, monthRetry: false } );
	}

	function nearest( open, direction ) {
		const { cursor, date } = state;
		if ( monthOf( cursor ) !== state.month ) {
			return open.includes( date ) ? date : open[ 0 ] ?? '';
		}
		const after = open.find( ( day ) => day >= cursor );
		const before = open.findLast( ( day ) => day <= cursor );
		// With no open day at all the cursor stays, so that the keys still lead out of the month.
		return ( direction < 0 ? before ?? after : after ?? before ) ?? cursor;
	}

	async function loadTimes( again = false ) {
		const turn = ++timesTurn;
		timesRequest?.abort();
		timesRequest = new AbortController();
		set( { status: 'loading', times: [], slow: false, retry: again } );
		const timer = setTimeout( () => turn === timesTurn && set( { slow: true } ), SLOW_AFTER );
		const { kind, data, message } = await request( `/availability?service=${ serviceId }&date=${ state.date }`, { signal: timesRequest.signal } );
		clearTimeout( timer );
		if ( turn !== timesTurn ) {
			return;
		}
		if ( 'ok' !== kind || ! Array.isArray( data.times ) ) {
			set( { status: 'error', message, slow: false, retry: false } );
			return;
		}
		const times = data.times.filter( ( free ) => state.date !== own.date || free !== own.time );
		set( {
			status: times.length ? 'ready' : 'empty',
			times,
			time: times.includes( state.time ) ? state.time : '',
			message: '',
			slow: false,
			retry: false,
		} );
	}

	/** Forgets every answer. Nothing is asked before open(). */
	function reset() {
		monthTurn++;
		timesTurn++;
		timesRequest?.abort();
		months.clear();
		set( { open: [], monthStatus: 'idle', monthSlow: false, monthRetry: false, times: [], time: '', status: 'idle', slow: false, retry: false } );
	}

	return {
		/** @type {SlotState} Read only. */
		state,
		/** The client's current start: { date, time }, '' without `exclude`. */
		own,

		/** Call when the picker comes into view, each time: loads what is missing or too old, and nothing else. */
		open() {
			loadMonth();
			if ( state.date && 'idle' === state.status ) {
				loadTimes();
			}
		},

		/** Another service: the time is cleared, the date stays. Then open(), when the picker is in view. */
		setService( id ) {
			if ( id !== serviceId ) {
				serviceId = id;
				reset();
			}
		},

		/** After a clash: what was loaded is out of date. Clears the time, keeps the date. Then open(). */
		refresh: reset,

		/** Takes one of the API's `alternatives` as the choice. Then open(), when the picker is in view. */
		setStart( iso ) {
			timesTurn++;
			timesRequest?.abort();
			const date = iso.slice( 0, 10 );
			set( { month: monthOf( date ), cursor: date, date, time: clock( iso ), times: [], status: 'idle', slow: false, retry: false } );
		},

		/** @param {number} step 1 or -1. */
		showMonth( step ) {
			const to = nextMonth( state.month, step );
			if ( state.first && to >= state.first && to <= state.last ) {
				Object.assign( state, { month: to, cursor: '' } );
				loadMonth();
			}
		},

		chooseDate( date ) {
			if ( ! state.open.includes( date ) || ( date === state.date && [ 'loading', 'ready' ].includes( state.status ) ) ) {
				return;
			}
			Object.assign( state, { date, cursor: date, time: '' } );
			loadTimes();
		},

		chooseTime( time ) {
			if ( state.times.includes( time ) ) {
				set( { time } );
			}
		},

		/**
		 * A key pressed in the calendar.
		 *
		 * @param {string} key KeyboardEvent.key.
		 * @return {boolean} Whether it is one of the calendar's; then the browser must not act on it.
		 */
		move( key ) {
			const { cursor, first, last, open } = state;
			const to = cursor && target( cursor, key, open );
			if ( ! to ) {
				return false;
			}
			const month = monthOf( to );
			if ( month === state.month ) {
				set( { cursor: to } );
			} else if ( month >= first && month <= last && ( 'ready' === state.monthStatus || key.startsWith( 'Page' ) ) ) {
				Object.assign( state, { month, cursor: to } );
				loadMonth( to < cursor && ! key.startsWith( 'Page' ) ? -1 : 1 );
			}
			return true;
		},

		retryMonth: () => loadMonth( 1, true ),
		retryTimes: () => loadTimes( true ),
	};
}

/** A button of the calendar or of the times. */
function button( css, attributes, ...content ) {
	const element = document.createElement( 'button' );
	element.type = 'button';
	element.className = css;
	Object.entries( attributes ).forEach( ( [ name, value ] ) => element.setAttribute( name, value ) );
	element.append( ...content );
	return element;
}

/**
 * Draws a picker into its printed markup and shows it. Nothing is asked before open().
 *
 * @param {HTMLElement} root The element with the id given to Frontend\SlotPicker::markup().
 * @param {Object} [options]
 * @param {number} [options.serviceId]
 * @param {string} [options.exclude]   See slotPicker().
 * @param {function(string, string): void} [options.onChange] With the chosen date and time whenever one changes; '' for none.
 * @return {ReturnType<typeof slotPicker>} The picker.
 */
export function attachSlotPicker( root, { serviceId, exclude, onChange = () => {} } = {} ) {
	const texts = JSON.parse( root.dataset.texts );
	const [ calendar, monthLine, monthAlert, times, timesLine, timesAlert ] = root.children;
	const [ previous, title, next ] = calendar.firstElementChild.children;
	const grid = calendar.lastElementChild;
	const weekdays = [ ...grid.children ];
	const [ label, , slots ] = times.children;

	/** The state as last drawn, and which month and times the buttons are of. */
	let drawn = {};
	let days = '';
	let offered = '';
	const heard = {};

	const picker = slotPicker( { serviceId, exclude, month: root.dataset.month, onChange: draw } );
	const { own } = picker;

	/** Says a text once for each new situation, unless the visitor is elsewhere on the page. */
	function say( topic, situation, text ) {
		if ( heard[ topic ] !== situation ) {
			heard[ topic ] = situation;
			if ( false !== root.checkVisibility?.() ) {
				announce( text );
			}
		}
	}

	function write( line, text ) {
		line.textContent = text;
		line.hidden = ! text;
	}

	/** An error stays in view, its button busy, while "Try again" is loading: the button has the focus. */
	function drawAlert( alert, failed, again, text ) {
		const [ reason ] = alert.getElementsByTagName( 'p' );
		const [ retry ] = alert.getElementsByTagName( 'button' );
		if ( failed ) {
			reason.textContent = text;
		}
		retry.setAttribute( 'aria-busy', String( again ) );
		alert.hidden = ! failed && ! again;
	}

	function drawCalendar( state ) {
		const { month, monthStatus, monthRetry, monthSlow } = state;
		const name = monthName( month );
		if ( title.textContent !== name ) {
			title.textContent = name;
			grid.setAttribute( 'aria-label', texts.dates.replace( '%s', () => name ) );
		}
		previous.disabled = ! state.first || month <= state.first;
		next.disabled = ! state.last || month >= state.last;

		if ( days !== month ) {
			days = month;
			grid.replaceChildren( ...weekdays, ...monthCells( month, [] ).map( ( cell ) => {
				if ( cell ) {
					return button( 'ish-cal__day', { 'data-date': cell.iso, 'aria-label': dateLong( cell.iso ) }, String( cell.day ) );
				}
				const blank = document.createElement( 'span' );
				blank.setAttribute( 'aria-hidden', 'true' );
				return blank;
			} ) );
		}
		for ( const day of grid.querySelectorAll( 'button' ) ) {
			const { date } = day.dataset;
			day.disabled = ! state.open.includes( date );
			day.tabIndex = date === state.cursor && ! day.disabled ? 0 : -1;
			day.setAttribute( 'aria-pressed', String( date === state.date ) );
		}
		grid.setAttribute( 'aria-busy', String( 'loading' === monthStatus ) );

		const failed = 'error' === monthStatus;
		const text = failed ? state.monthMessage || texts.monthError : '';
		const empty = 'ready' === monthStatus && ! state.open.length ? texts.monthEmpty : '';
		const loading = monthSlow ? texts.monthLoading : '';
		write( monthLine, empty || ( monthRetry ? '' : loading ) );
		drawAlert( monthAlert, failed, monthRetry, text );
		say( 'month', [ month, monthStatus, monthSlow ].join(), empty || loading || ( drawn.monthRetry ? text : '' ) );
	}

	function drawTimes( state ) {
		const { date, status, retry, slow } = state;
		const ready = 'ready' === status;
		const heading = ready ? texts.times.replace( '%s', () => dateShort( date ) ) : '';
		if ( ready ) {
			const key = [ date, ...state.times ].join();
			if ( offered !== key ) {
				offered = key;
				label.textContent = heading;
				// The client's own time is shown to them as such, as in the prototype. Other booked times never are.
				const mine = own.date === date && own.time ? [ own.time ] : [];
				slots.replaceChildren( ...[ ...state.times, ...mine ].sort().map( ( time ) => {
					const slot = button( 'fo-slot', { 'data-time': time }, time );
					if ( mine.includes( time ) ) {
						const note = document.createElement( 'span' );
						note.className = 'ish-slot__note';
						note.textContent = texts.own;
						slot.append( note );
						slot.disabled = true;
					}
					return slot;
				} ) );
			}
			for ( const slot of slots.children ) {
				slot.setAttribute( 'aria-pressed', String( slot.dataset.time === state.time ) );
			}
		}
		times.hidden = ! ready;

		const failed = 'error' === status;
		const text = failed ? state.message || texts.error : '';
		const empty = 'empty' === status ? texts.empty : '';
		const loading = slow ? texts.loading : '';
		write( timesLine, empty || ( retry ? '' : loading ) );
		drawAlert( timesAlert, failed, retry, text );
		say( 'times', [ date, status, slow ].join(), heading || empty || loading || ( drawn.retry ? text : '' ) );
	}

	/** Whatever had the focus may be gone now, or disabled: it goes to the nearest thing that took its place. */
	function placeFocus( before, wasInGrid ) {
		const day = grid.querySelector( '[tabindex="0"]' );
		if ( wasInGrid ) {
			if ( before !== day ) {
				moveFocus( day, grid );
			}
		} else if ( ( before === previous || before === next ) && before.disabled ) {
			moveFocus( previous, next, day, grid );
		} else if ( monthAlert.hidden && monthAlert.contains( before ) ) {
			moveFocus( day, grid );
		} else if ( timesAlert.hidden && timesAlert.contains( before ) ) {
			moveFocus( label, timesLine );
		}
	}

	function draw( state ) {
		const before = root.ownerDocument.activeElement;
		const wasInGrid = grid.contains( before );
		drawCalendar( state );
		drawTimes( state );
		placeFocus( before, wasInGrid );
		const changed = drawn.date !== state.date || drawn.time !== state.time;
		drawn = { ...state };
		if ( changed ) {
			onChange( state.date, state.time );
		}
	}

	root.addEventListener( 'click', ( event ) => {
		const pressed = event.target.closest( 'button' );
		if ( ! pressed ) {
			return;
		}
		if ( pressed === previous || pressed === next ) {
			picker.showMonth( pressed === next ? 1 : -1 );
		} else if ( pressed.dataset.date ) {
			picker.chooseDate( pressed.dataset.date );
		} else if ( pressed.dataset.time ) {
			picker.chooseTime( pressed.dataset.time );
		} else if ( monthAlert.contains( pressed ) && ! picker.state.monthRetry ) {
			picker.retryMonth();
		} else if ( timesAlert.contains( pressed ) && ! picker.state.retry ) {
			picker.retryTimes();
		}
	} );
	grid.addEventListener( 'keydown', ( event ) => {
		// With a modifier it is the browser's: Alt and an arrow is Back.
		if ( ! event.altKey && ! event.ctrlKey && ! event.metaKey && ! event.shiftKey && picker.move( event.key ) ) {
			event.preventDefault();
		}
	} );

	drawn = { ...picker.state };
	draw( picker.state );
	root.hidden = false;
	return picker;
}

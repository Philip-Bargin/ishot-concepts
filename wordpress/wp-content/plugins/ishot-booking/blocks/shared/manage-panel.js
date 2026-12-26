/**
 * One booking of a client: see, move or cancel it (src/pages/ManageBooking.jsx). Two parts:
 *
 *   managePanel()        what is asked and what the answers mean, without a page
 *   attachManagePanel()  the same, behind the markup of Frontend\ManagePanel
 *
 * How the booking is reached is the caller's: an emailed link, or the client's account. Whether it can be changed, until when
 * and to which times are the API's answers: no booking rule here. What each answer guarantees is in
 * docs/phase-3e-integration.md.
 */
import { getContext, store } from '@wordpress/interactivity';
import { dateLong, dateShort, duration, money, range, time as clock } from './settings.js';
import { announce, moveFocus } from './focus.js';
import { attachSlotPicker } from './slot-picker.js';

/** The statuses in which the studio holds the time for the client. */
const HELD = [ 'requested', 'pending_deposit', 'confirmed' ];
/** The refusals that are about the booking, not about the new time. */
const CLOSED = [ 'ishot_not_changeable', 'ishot_past_cutoff', 'ishot_too_many_changes' ];
const LIMITED_WAIT = 30;
const BUSY_WAIT = 2;
/** A proxy may name any time; the server itself says 2. */
const MAX_WAIT = 30;

/** Each has its texts in Frontend\ManagePanel::notices(), in this order. The first two are good news. */
export const NOTICES = [ 'cancelled', 'rescheduled', 'conflict', 'conflictNone', 'refused', 'closed', 'updated', 'check', 'limited', 'busy', 'unknown', 'unconfirmed', 'forbidden', 'reload', 'lostReload' ];

/**
 * @typedef {Object} Change `{ action: 'cancel' }` or `{ action: 'reschedule', start: 'YYYY-MM-DDTHH:MM' }`, as the API takes it.
 *
 * @typedef {Object} PanelState
 * @property {'loading'|'ready'|'gone'|'none'|'failed'|'reload'} status `gone`: no such booking, or no longer. `none`: load() had nothing
 *                                    to ask for. `failed`: it may be there. `reload`: only after a reload of the page.
 * @property {boolean}     limited    Failed because of too many requests.
 * @property {Object|null} booking    The API's last answer, when ready.
 * @property {'view'|'reschedule'|'cancel'} mode
 * @property {{kind: string, title?: string, alternatives?: string[], retry?: boolean}|null} notice What became of the last
 *                                    change: `kind` is one of NOTICES, `title` the server's own sentence.
 * @property {boolean}     busy       A request is on its way: presses do nothing.
 * @property {boolean}     waiting    The server asked to wait: neither do they then.
 * @property {number}      timeGone   Grows whenever the chosen time turned out not to be free.
 */

/**
 * @param {Object} options
 * @param {function(): Promise<Object>} options.load         Asks for the booking: an Outcome of request(), or `{ kind: 'none' }`.
 * @param {function(Change): Promise<Object>} options.change Sends a change: an Outcome of request().
 * @param {function(PanelState): void} [options.onChange]    After every change of the state.
 */
export function managePanel( { load, change, onChange = () => {} } ) {
	const state = { status: 'loading', limited: false, booking: null, mode: 'view', notice: null, busy: false, waiting: false, timeGone: 0 };
	/**
	 * The change whose answer was lost: `{ body, before, isSaved }`, with the booking as it was before. It may be saved, or is
	 * (`isSaved`: the server said so). Before anything else is sent, the booking is looked at.
	 */
	let unsure = null;
	/** What "Try again" does. */
	let again = null;
	let waitTimer;
	/** Counts open() and close(): what an earlier booking still answers is ignored. */
	let turn = 0;

	const set = ( changes ) => {
		Object.assign( state, changes );
		onChange( state );
	};

	function wait( seconds ) {
		clearTimeout( waitTimer );
		state.waiting = seconds > 0;
		if ( state.waiting ) {
			waitTimer = setTimeout( () => set( { waiting: false } ), Math.min( seconds, MAX_WAIT ) * 1000 );
		}
	}

	/** Whether the booking is as the change wanted it. */
	const isDone = ( { action, start } ) => {
		const { booking } = state;
		return 'cancel' === action ? 'cancelled' === booking.status : HELD.includes( booking.status ) && booking.start.slice( 0, 16 ) === start;
	};

	/**
	 * Takes the booking from an answer.
	 *
	 * @return {boolean} Whether there is one in it, or the certainty that there is none. If not, nothing has changed.
	 */
	function take( { kind, data } ) {
		if ( 'ok' === kind && data?.reference ) {
			Object.assign( state, { status: 'ready', booking: data } );
			return true;
		}
		if ( 'gone' === kind || 'none' === kind ) {
			Object.assign( state, { status: kind, booking: null, mode: 'view', notice: null } );
			unsure = null;
			return true;
		}
		return false;
	}

	function fail( { kind, retryAfter } ) {
		const limited = 'limited' === kind;
		wait( limited ? LIMITED_WAIT : retryAfter ?? 0 );
		Object.assign( state, { status: 'reload' === kind ? kind : 'failed', limited, booking: null, mode: 'view', notice: null } );
		unsure = null;
	}

	/** The change is saved. */
	function succeed( { action } ) {
		Object.assign( state, { mode: 'view', notice: { kind: 'cancel' === action ? 'cancelled' : 'rescheduled' } } );
	}

	/** Shows the booking as it is now, and why nothing was changed. */
	async function showCurrent( notice, isMine ) {
		const outcome = await load();
		if ( ! isMine() ) {
			return;
		}
		if ( ! take( outcome ) ) {
			fail( outcome );
		} else if ( state.booking ) {
			Object.assign( state, { mode: 'view', notice } );
		}
	}

	/** It is not known what became of a change. `next` is what the person wants now: another change perhaps, or none. */
	function doubt( lost, next, seconds ) {
		unsure = lost;
		again = next;
		wait( seconds );
		state.notice = { kind: lost.isSaved ? 'unconfirmed' : 'unknown', retry: true };
	}

	/**
	 * Looks what became of a lost change, and shows it. True only when it was not saved and the booking is as it was: then
	 * another one can be sent, and its answer can say that the booking is unchanged. If it cannot be seen, "Try again" does `next`.
	 */
	async function isUndone( lost, next, isMine ) {
		const outcome = await load();
		if ( ! isMine() ) {
			return false;
		}
		if ( ! take( outcome ) ) {
			if ( 'reload' === outcome.kind ) {
				// Asking again cannot help any more, and whether the booking has changed is still not known.
				unsure = lost;
				state.notice = { kind: 'lostReload' };
				return false;
			}
			doubt( lost, next, 'limited' === outcome.kind ? LIMITED_WAIT : outcome.retryAfter ?? 0 );
			return false;
		}
		if ( ! state.booking ) {
			return false;
		}
		unsure = null;
		if ( isDone( lost.body ) ) {
			succeed( lost.body );
			return false;
		}
		const { status, start } = state.booking;
		if ( lost.isSaved || status !== lost.before.status || start !== lost.before.start ) {
			// Changed since, by the studio or in another tab. Nothing is sent over that, and nobody can say who did what.
			Object.assign( state, { mode: 'view', notice: { kind: 'check' } } );
			return false;
		}
		return true;
	}

	async function send( body, isMine ) {
		const lost = unsure;
		const next = () => apply( body );
		if ( lost ) {
			if ( ! ( await isUndone( lost, next, isMine ) ) ) {
				return;
			}
			if ( ! ( 'cancel' === body.action ? state.booking.can_cancel : state.booking.can_reschedule ) ) {
				Object.assign( state, { mode: 'view', notice: { kind: 'check' } } );
				return;
			}
		}

		const before = state.booking;
		const outcome = await change( body );
		if ( ! isMine() ) {
			return;
		}
		const { kind, code, message, alternatives, retryAfter } = outcome;
		// The lost change may have been slow, and saved only after that look.
		if ( lost && ! [ 'ok', 'gone', 'unknown' ].includes( kind ) && ! ( await isUndone( lost, next, isMine ) ) ) {
			return;
		}
		const isMove = 'reschedule' === body.action;
		switch ( kind ) {
			case 'ok':
				if ( take( outcome ) && isDone( body ) ) {
					succeed( body );
				} else {
					doubt( { body, before }, next, 0 );
				}
				return;
			case 'gone':
				take( outcome );
				return;
			case 'conflict':
				state.timeGone++;
				state.notice = { kind: alternatives.length ? 'conflict' : 'conflictNone', alternatives };
				return;
			case 'stale':
				await showCurrent( { kind: 'updated' }, isMine );
				return;
			case 'refused':
				if ( isMove && ! CLOSED.includes( code ) ) {
					state.timeGone++;
					state.notice = { kind, title: message };
				} else {
					await showCurrent( { kind: 'closed', title: message }, isMine );
				}
				return;
			case 'invalid':
				if ( isMove ) {
					state.timeGone++;
					state.notice = { kind: 'refused', title: message };
				} else {
					doubt( { body, before }, next, 0 );
				}
				return;
			case 'limited':
				wait( LIMITED_WAIT );
				state.notice = { kind };
				return;
			case 'busy':
				wait( retryAfter ?? BUSY_WAIT );
				again = next;
				state.notice = { kind, retry: true };
				return;
			case 'reload':
				state.notice = { kind };
				return;
			case 'signin':
			case 'forbidden':
				state.notice = { kind: 'forbidden' };
				return;
		}
		if ( 'ishot_unconfirmed' !== code ) {
			doubt( { body, before }, next, retryAfter ?? 0 );
			return;
		}
		// It was saved, and only the answer to show is missing: look when the server says, never send it again.
		await new Promise( ( resolve ) => setTimeout( resolve, Math.min( retryAfter ?? BUSY_WAIT, MAX_WAIT ) * 1000 ) );
		if ( isMine() ) {
			await isUndone( { body, before, isSaved: true }, next, isMine );
		}
	}

	/** Runs one thing at a time. */
	async function run( work ) {
		if ( state.busy || state.waiting ) {
			return;
		}
		const mine = turn;
		set( { busy: true } );
		await work( () => mine === turn );
		if ( mine === turn ) {
			set( { busy: false } );
		}
	}

	const apply = ( body ) => run( ( isMine ) => send( body, isMine ) );

	/** Leaves the question. After a lost answer the booking is looked at again: it may have changed after all. */
	async function keep() {
		if ( state.busy ) {
			return;
		}
		if ( ! unsure ) {
			set( { mode: 'view', notice: null } );
			return;
		}
		again = keep; // Not the change: the person has just decided against it.
		if ( state.waiting ) {
			set( { mode: 'view' } );
			return;
		}
		await run( async ( isMine ) => {
			if ( await isUndone( unsure, keep, isMine ) ) {
				Object.assign( state, { mode: 'view', notice: null } );
			} else if ( isMine() ) {
				state.mode = 'view';
			}
		} );
	}

	/** Forgets the booking, and ignores what is still answered about it. */
	function clear( busy ) {
		turn++;
		unsure = null;
		again = null;
		wait( 0 );
		set( { status: 'loading', limited: false, booking: null, mode: 'view', notice: null, busy } );
	}

	return {
		/** @type {PanelState} Read only. */
		state,

		/** The person has left the booking. A change on its way may still be saved: change() sees its answer. */
		close: () => clear( false ),

		/**
		 * The page can ask for nothing more, as a request beside the panel's own has shown.
		 *
		 * @return {boolean} Whether the panel says so. Not while a change is on its way: its answer will tell.
		 */
		expire() {
			if ( state.busy || ! state.booking ) {
				return false;
			}
			const isTold = [ 'reload', 'lostReload' ].includes( state.notice?.kind );
			if ( ! isTold || 'view' !== state.mode ) {
				set( { mode: 'view', notice: isTold ? state.notice : { kind: unsure ? 'lostReload' : 'reload' } } );
			}
			return true;
		},

		/** Loads the booking load() stands for now. Forgets the one before it. */
		async open() {
			clear( true );
			const mine = turn;
			const outcome = await load();
			if ( mine !== turn ) {
				return;
			}
			if ( ! take( outcome ) ) {
				fail( outcome );
			}
			set( { busy: false } );
		},

		/** @param {'reschedule'|'cancel'} mode Opens that question. Nothing is sent yet. */
		ask( mode ) {
			const { booking, busy } = state;
			if ( ! busy && booking && ( 'cancel' === mode ? booking.can_cancel : booking.can_reschedule ) ) {
				set( { mode, notice: null } );
			}
		},

		keep,

		/** Sends the change. Never by itself: only when the person presses. */
		apply,

		/** "Try again" of the notice. */
		retry: () => again?.(),

		/** The person went on: the notice has been read. */
		dismiss() {
			if ( state.notice ) {
				set( { notice: null } );
			}
		},
	};
}

/** '%1$s' or '%s' in a translated text. */
export const fill = ( text, ...values ) => text.replace( /%(?:(\d)\$)?s/g, ( all, number = 1 ) => values[ number - 1 ] );
const when = ( iso ) => `${ dateLong( iso ) }, ${ clock( iso ) }`;

let root;
let panel;
let picker;
/** The booking's start the picker was last begun with. */
let pickedFor = '';
/** The state last seen by arrive(), and what had the focus before it changed. */
let shown = null;
let focused = null;
/** The booking is loaded because the person asked again: Safari gives a pressed button no focus to follow. */
let reloading = false;

/** After a double press the second one is not meant for what has just appeared in its place. */
const isRepeated = ( { detail } ) => detail > 1;
const isGood = ( notice ) => [ 'cancelled', 'rescheduled' ].includes( notice?.kind );

const { state } = store( 'ishot/manage-panel', {
	state: {
		get isReady() {
			return 'ready' === state.panel.status;
		},
		get isLoading() {
			return 'loading' === state.panel.status;
		},
		get isFailed() {
			return 'failed' === state.panel.status;
		},
		/** The sign-in of the account page has ended. */
		get isOutdated() {
			return 'reload' === state.panel.status;
		},
		get headTitle() {
			return state.isReady ? '' : state.texts.heads[ state.panel.status ][ 0 ];
		},
		get headLead() {
			const { status, limited } = state.panel;
			return state.isReady ? '' : state.texts.heads[ limited ? 'limited' : status ][ 1 ];
		},
		/** Of one status badge. */
		get isStatus() {
			return getContext().status === state.panel.booking?.status;
		},
		get reference() {
			return state.isReady ? fill( state.texts.reference, state.panel.booking.reference ) : '';
		},
		get inView() {
			return state.isReady && 'view' === state.panel.mode;
		},
		get isMoving() {
			return 'reschedule' === state.panel.mode;
		},
		get isCancelling() {
			return 'cancel' === state.panel.mode;
		},

		get hasSuccess() {
			return isGood( state.panel.notice );
		},
		get hasProblem() {
			return Boolean( state.panel.notice ) && ! state.hasSuccess;
		},
		get successText() {
			return state.hasSuccess ? fill( state.texts.notices[ state.panel.notice.kind ][ 0 ], when( state.panel.booking.start ) ) : '';
		},
		get problemTitle() {
			const { notice } = state.panel;
			return state.hasProblem ? notice.title || state.texts.notices[ notice.kind ][ 0 ] : '';
		},
		get problemText() {
			return state.hasProblem ? state.texts.notices[ state.panel.notice.kind ][ 1 ] : '';
		},
		get alternatives() {
			return state.panel.notice?.alternatives ?? [];
		},
		get hasAlternatives() {
			return state.alternatives.length > 0;
		},
		get alternative() {
			const { start } = getContext();
			return `${ dateShort( start ) }, ${ clock( start ) }`;
		},
		get canRetry() {
			return Boolean( state.panel.notice?.retry );
		},
		get canReload() {
			return [ 'reload', 'lostReload' ].includes( state.panel.notice?.kind );
		},

		get isRequested() {
			return 'requested' === state.panel.booking?.status;
		},
		get needsDeposit() {
			return 'pending_deposit' === state.panel.booking?.status;
		},
		get heldUntil() {
			const until = state.panel.booking?.hold_expires_at;
			return until ? fill( state.texts.until, when( until ) ) : '';
		},
		get amount() {
			if ( ! state.needsDeposit ) {
				return '';
			}
			const { amount, currency } = state.panel.booking.deposit;
			const text = money( amount, currency );
			return text ? fill( state.texts.amount, text ) : state.texts.noAmount;
		},
		get quote() {
			return state.needsDeposit ? fill( state.texts.quote, state.panel.booking.reference ) : '';
		},
		/** One per line: text, never HTML. */
		get instructions() {
			const text = ( state.needsDeposit && state.panel.booking.deposit.instructions ) || '';
			return text ? text.split( /\r\n|\r|\n/ ).map( ( line, id ) => ( { id, text: line || '\u00a0' } ) ) : [];
		},

		/** Why there is nothing to do any more; '' for a booking that is held, or done as planned. */
		get ended() {
			return state.texts.ended[ state.panel.booking?.status ] ?? '';
		},
		get hasExpired() {
			return 'expired' === state.panel.booking?.status;
		},
		get bookAgain() {
			const { id } = state.panel.booking?.service ?? {};
			const url = new URL( state.bookUrl );
			if ( id ) {
				url.searchParams.set( 'service', id );
			}
			return url.href;
		},
		get hasProgress() {
			return state.inView && ! state.ended;
		},
		/** Of one step of the progress. */
		get stepDone() {
			const { status, deposit } = state.panel.booking ?? {};
			const confirmed = [ 'confirmed', 'completed' ].includes( status );
			return {
				requested: Boolean( status ),
				deposit: 'received' === deposit?.status || ( confirmed && 'none' === deposit?.status ),
				confirmed,
				session: 'completed' === status,
			}[ getContext().step ];
		},
		get stepLabel() {
			const { step } = getContext();
			return state.texts.steps[ 'deposit' === step && state.stepDone && 'none' === state.panel.booking.deposit.status ? 'noDeposit' : step ];
		},
		get stepNote() {
			return state.texts[ state.stepDone ? 'done' : 'toCome' ];
		},

		get isHeld() {
			return state.inView && HELD.includes( state.panel.booking.status );
		},
		get cannotMove() {
			return state.panel.booking?.can_reschedule ? null : 'true';
		},
		get cannotCancel() {
			return state.panel.booking?.can_cancel ? null : 'true';
		},
		get isClosed() {
			return Boolean( state.cannotMove && state.cannotCancel );
		},
		get deadline() {
			const until = state.panel.booking?.change_deadline;
			const moves = state.cannotMove ? 'moved' : 'open';
			return until ? fill( state.texts[ state.isClosed ? 'closed' : moves ], when( until ) ) : '';
		},

		get question() {
			if ( ! state.isCancelling ) {
				return '';
			}
			const { start } = state.panel.booking;
			return fill( state.texts.question, state.service, dateLong( start ), clock( start ) );
		},
		/** Why "Confirm new time" does nothing now. */
		get moveHint() {
			return state.waitHint || ( state.chosen ? '' : state.texts.choose );
		},
		get waitHint() {
			return state.panel.waiting ? state.texts.wait : '';
		},
		get cannotConfirm() {
			return ! state.panel.busy && ( state.panel.waiting || ! state.chosen ) ? 'true' : null;
		},
		get mustWait() {
			return state.panel.waiting ? 'true' : null;
		},
		get locked() {
			return state.panel.busy ? 'true' : null;
		},

		get service() {
			return state.panel.booking?.service.title || state.texts.session;
		},
		get date() {
			return dateShort( state.panel.booking?.start );
		},
		get time() {
			return range( state.panel.booking?.start, state.panel.booking?.end );
		},
		get duration() {
			const { start, end } = state.panel.booking ?? {};
			return duration( ( Date.parse( end ) - Date.parse( start ) ) / 60000 );
		},
		get location() {
			return state.panel.booking?.location ?? '';
		},
	},
	actions: {
		reloadPage: () => window.location.reload(),
		reload() {
			if ( ! state.panel.busy && ! state.panel.waiting ) {
				reloading = true;
				panel.open();
			}
		},
		move( event ) {
			if ( ! isRepeated( event ) ) {
				panel.ask( 'reschedule' );
			}
		},
		cancel( event ) {
			if ( ! isRepeated( event ) ) {
				panel.ask( 'cancel' );
			}
		},
		keep( event ) {
			if ( ! isRepeated( event ) ) {
				panel.keep();
			}
		},
		confirmMove( event ) {
			if ( state.chosen && ! isRepeated( event ) ) {
				panel.apply( { action: 'reschedule', start: state.chosen } );
			}
		},
		confirmCancel( event ) {
			if ( ! isRepeated( event ) ) {
				panel.apply( { action: 'cancel' } );
			}
		},
		retry( event ) {
			if ( ! isRepeated( event ) ) {
				panel.retry();
			}
		},
		takeAlternative() {
			picker.setStart( getContext().start ); // Its onChange dismisses the notice.
			picker.open();
		},
	},
	callbacks: {
		/** After the page shows another state: the focus goes to what is new, or to what took the place of what had it. */
		arrive() {
			const now = state.panel;
			if ( ! root || now === shown ) {
				return;
			}
			const before = shown;
			shown = now;
			const find = ( id ) => root.querySelector( `#${ id }` );
			const heading = { reschedule: 'm-move', cancel: 'm-cancel' }[ now.mode ];
			// draw() has begun the picker again, or the days are out of date: either way it has to ask.
			if ( 'reschedule' === now.mode && ( before.mode !== now.mode || before.timeGone !== now.timeGone || before.booking?.start !== now.booking?.start ) ) {
				picker.open();
			}
			const titles = [ find( 'manage-title' ), find( 'manage-head' ) ];
			let reached = null;
			if ( now.notice && now.notice !== before.notice ) {
				reached = moveFocus( find( isGood( now.notice ) ? 'm-success' : 'm-problem' ), ...titles );
			} else if ( now.mode !== before.mode ) {
				reached = moveFocus( find( heading ?? { reschedule: 'm-to-move', cancel: 'm-to-cancel' }[ before.mode ] ), ...titles );
			} else if ( ( focused && ! focused.checkVisibility() ) || ( reloading && 'loading' !== now.status ) ) {
				reached = moveFocus( heading && find( heading ), ...titles );
			}
			reloading &&= 'loading' === now.status;
			if ( now.busy && ! before.busy && now.booking ) {
				announce( state.texts.saving );
			} else if ( now.status !== before.status && 'loading' !== now.status && ! titles.includes( reached ) ) { // A title that has the focus is read.
				announce( state.isReady ? state.texts.loaded : state.headTitle );
			}
		},
	},
} );

/**
 * Puts a panel behind its printed markup. Then open().
 *
 * @param {HTMLElement} element Has the markup of Frontend\ManagePanel in it.
 * @param {Object}   options
 * @param {Function} options.load   See managePanel().
 * @param {Function} options.change See managePanel().
 * @param {Function} options.times  Asks where the booking can move to: `ask` of slotPicker().
 * @return {ReturnType<typeof managePanel>} The panel.
 */
export function attachManagePanel( element, { load, change, times } ) {
	root = element;
	panel = managePanel( { load, change, onChange: draw } );
	picker = attachSlotPicker( root.querySelector( '#resched' ), {
		async ask( ...args ) {
			const outcome = await times( ...args );
			if ( 'reload' === outcome.kind && panel.expire() ) {
				picker.restart( pickedFor ); // Its own "Try again" could not help.
			}
			return outcome;
		},
		onChange( date, time, lost ) {
			state.chosen = date && time ? `${ date }T${ time }` : '';
			state.lost = state.texts.lost[ lost ] ?? '';
			announce( state.lost );
			if ( time ) {
				panel.dismiss();
			}
		},
	} );
	state.started = true;
	return panel;
}

function draw( next ) {
	const start = next.booking?.start ?? '';
	if ( start !== pickedFor ) {
		pickedFor = start;
		picker.restart( start );
	} else if ( next.timeGone !== state.panel.timeGone ) {
		picker.refresh();
	}
	const { activeElement } = document;
	focused = root.contains( activeElement ) ? activeElement : null;
	shown ??= state.panel;
	state.panel = { ...next };
}

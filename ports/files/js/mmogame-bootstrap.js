/**
 * Bootstraps Octopus Learning Games frontend scripts.
 *
 * @package OctopusLearningGames
 */

(function ( window, document, wp ) {
	'use strict';

	const qs = function ( selector, element ) {
		element = element || document;
		return element.querySelector( selector );
	};

	function requestFullscreen( element ) {
		const fn = element.requestFullscreen || element.webkitRequestFullscreen;
		return fn ? fn.call( element ) : Promise.resolve();
	}

	function exitFullscreen() {
		const fn = document.exitFullscreen || document.webkitExitFullscreen;
		return fn ? fn.call( document ) : Promise.resolve();
	}

	function getGameClass( type, mode ) {
		const key  = String( type || '' ).toLowerCase() + String( mode || '' ).toLowerCase();
		const quiz = window.MMOGAME && window.MMOGAME.quiz ? window.MMOGAME.quiz : {};

		const hangman = window.MMOGAME && window.MMOGAME.hangman ? window.MMOGAME.hangman : {};
		const anagram = window.MMOGAME && window.MMOGAME.anagram ? window.MMOGAME.anagram : {};
		const crossword = window.MMOGAME && window.MMOGAME.crossword ? window.MMOGAME.crossword : {};
        const collaborative = window.MMOGAME?.quizCollaboration;
        if (String(type).toLowerCase() === 'quiz' && collaborative?.modes.includes(String(mode).toLowerCase())) {
            return collaborative.MmoGame_Quiz_Collaboration;
        }
        const sharedAnagram = window.MMOGAME?.anagramShared;
        if (String(type).toLowerCase() === 'anagram' && sharedAnagram && Object.hasOwn(sharedAnagram.modes, String(mode).toLowerCase())) {
            return sharedAnagram.MmoGame_Anagram_Shared;
        }
        const wordsearch = window.MMOGAME?.wordsearch;
        if (String(type).toLowerCase() === 'wordsearch') {
            return wordsearch && Object.hasOwn(wordsearch.modes, String(mode).toLowerCase()) ? wordsearch.MmoGame_WordSearch : null;
        }
        const syllable = window.MMOGAME?.syllable;
        if (String(type).toLowerCase() === 'syllable') {
            return syllable && Object.hasOwn(syllable.modes, String(mode).toLowerCase()) ? syllable.MmoGame_Syllable : null;
        }
        const snakes = window.MMOGAME?.snakes;
        if (String(type).toLowerCase() === 'snakes') {
            return snakes && Object.hasOwn(snakes.modes, String(mode).toLowerCase()) ? snakes.MmoGame_Snakes : null;
        }
        const pwn = window.MMOGAME?.pwn;
        if (String(type).toLowerCase() === 'pwn') {
            return pwn && Object.hasOwn(pwn.modes, String(mode).toLowerCase()) ? pwn.MmoGame_Pwn : null;
        }
		const registry = {
			crosswordalone: crossword.MmoGame_Crossword,
			crosswordaduel: crossword.MmoGame_Crossword,
			crosswordsplit: crossword.MmoGame_Crossword,
			crosswordsplitrace: crossword.MmoGame_Crossword,
			crosswordcooperative: crossword.MmoGame_Crossword,
			anagramalone: anagram.MmoGame_Anagram,
			anagramaduel: anagram.MmoGame_Anagram,
			anagramsplit: anagram.MmoGame_Anagram,
			hangmanalone: hangman.MmoGame_Hangman_Modes,
			hangmansplit: hangman.MmoGame_Hangman_Modes,
			hangmanaduel: hangman.MmoGame_Hangman_Modes,
			hangmanstep: hangman.MmoGame_Hangman_Modes,
			quizalone: quiz.MmoGame_Quiz_Alone,
			quizaduel: quiz.MmoGame_Quiz_Aduel,
			quizsplit: quiz.MmoGame_Quiz_Split
		};

		return registry[key] || null;
	}

	function patchSession( game, session ) {
		game.mmogameSession = session;

		if (typeof game.callExternal !== 'function') {
			return;
		}

		const originalCallExternal = game.callExternal.bind( game );

		game.callExternal = function ( methodname, args ) {
			const safeArgs = args && typeof args === 'object' ? args : {};
			return originalCallExternal(
				methodname,
				{ ...safeArgs, session: this.mmogameSession}
			);
		};
	}

	function showError( root, message ) {
		root.textContent = '';
		const div		 = document.createElement( 'div' );
		div.className	 = 'mmogame-error';
		div.textContent  = message;
		root.appendChild( div );
	}

	function initOne( wrapper ) {
		const launch  = qs( '.mmogame-launch', wrapper );
		const overlay = qs( '.mmogame-overlay', wrapper );
		const root	  = qs( '.mmogame-root', wrapper );

		window.MMOGAME			 = window.MMOGAME || {};
		window.MMOGAME.quiz		 = window.MMOGAME.quiz || {};
		window.MMOGAME.ajaxUrl   = wrapper.dataset.ajaxUrl || '';
		window.MMOGAME.nonce	 = wrapper.dataset.nonce || '';
		window.MMOGAME.pluginUrl = wrapper.dataset.pluginUrl || '';

		if ( ! launch || ! overlay || ! root ) {
			return;
		}

		const fullscreen = false;
		let game		 = null;
		let isOpen		 = false;

		function onKey(event) {
			if (event.key === 'Escape' && !event.defaultPrevented && !game?.handlesEscape?.()) {
				close();
			}
		}

		function close() {
			if ( ! isOpen ) {
				return;
			}

			document.removeEventListener( 'keydown', onKey );
			if (game && typeof game.dispose === 'function') { game.dispose(); }
			root.textContent = '';
			overlay.classList.remove( 'is-open' );
			overlay.setAttribute( 'aria-hidden', 'true' );

			if ( fullscreen ) {
				exitFullscreen().catch( function () {} );
			}

			game   = null;
			isOpen = false;
		}

		function startGame() {
			const id		= Number( wrapper.dataset.id || 0 );
			const session   = String( wrapper.dataset.session || '' );
			const type		= String( wrapper.dataset.type || 'quiz' );
			const mode		= String( wrapper.dataset.mode || 'alone' );
			const kinduser  = String( wrapper.dataset.kinduser || 'guid' ) || 'guid';
			const GameClass = getGameClass( type, mode );

			if ( ! GameClass ) {
				showError( root, 'Game JavaScript class not found: ' + type + mode );
				return;
			}

			try {
				game		   = new GameClass();
				game.body	   = root;
				game.wrapper  = wrapper;
				game.mmogameid = id;
				patchSession( game, session );

				if ( typeof game.setColors === 'function' && typeof game.sortColors === 'function' ) {
					game.setColors( game.sortColors( [4506098, 6202559, 3565683, 2310181, 6189872] ) );
				}

				Promise.resolve( game.gateOpen( id, 0, kinduser, '', null, window.location.href ) ).catch(
					function ( error ) {
						showError( root, error && error.message ? error.message : 'Failed to start game.' );
					}
				);
			} catch (error) {
				showError( root, error && error.message ? error.message : 'Failed to start game.' );
			}
		}

		launch.addEventListener(
			'click',
			function ( event ) {
				event.preventDefault();

				if ( isOpen ) {
					return;
				}

				isOpen = true;
				overlay.classList.add( 'is-open' );
				overlay.setAttribute( 'aria-hidden', 'false' );
				document.addEventListener( 'keydown', onKey );

				if ( fullscreen ) {
					requestFullscreen( overlay ).finally( startGame );
				} else {
					startGame();
				}
			}
		);

		const closeButton = qs( '.mmogame-close', wrapper );

		if ( closeButton ) {
			closeButton.addEventListener(
				'click',
				function ( event ) {
					event.preventDefault();
					close();
				}
			);
		}
	}

	function boot() {
		document.querySelectorAll( '.mmogame-wrapper' ).forEach( initOne );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
})( window, document, wp );
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Shared Snakes client for independent, asynchronous, competitive and cooperative play.
 *
 * @module mmogametype_snakes/mmogametypesnakessplit
 * @copyright 2026 Vasilis Daloukas
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
(function(window, document) {
    'use strict';
    const Board = window.MMOGAME.snakesBoard;
    const translations = {"el": {"above": "Ερώτηση πάνω από το ταμπλό", "accuracy": "Ευστοχία", "again": "Παίξε ξανά", "answer": "Η απάντησή σου", "attempts": "Γύροι που ξεκίνησαν", "auto": "Δίπλα στο ταμπλό όταν υπάρχει χώρος", "available": "Διαθέσιμες ερωτήσεις", "background": "Ταμπλό", "below": "Ερώτηση κάτω από το ταμπλό", "board": "Γύρος", "board1": "8 × 8 · Αρχικό · 4 φίδια και 4 σκάλες", "board2": "6 × 6 · Αρχικό · 3 φίδια και 3 σκάλες", "board3": "8 × 8 · Πράσινο · 4 φίδια και 4 σκάλες", "board4": "6 × 6 · Πράσινο · 3 φίδια και 3 σκάλες", "boardhelp": "Επίλεξε 3–12 γραμμές και στήλες. Αφετηρία κάτω αριστερά. Γράψε πρώτα το μικρότερο τετράγωνο σε κάθε ζεύγος. Το L2-9 ανεβάζει από το 2 στο 9 και το S4-11 κατεβάζει από το 11 στο 4. Χρησιμοποίησε κάθε άκρο μία φορά. Χώρισε τα ζεύγη με κόμματα ή άφησε το πεδίο κενό. Χωρίς εικόνα το παιχνίδι σχεδιάζει το ταμπλό. Η δική σου εικόνα πρέπει να περιέχει αριθμούς, φίδια και σκάλες. Τα περιθώρια είναι ποσοστά από 0 έως 30 με σειρά αριστερά, πάνω, δεξιά, κάτω.", "boardlabel": "Ταμπλό παιχνιδιού", "choose": "Διάλεξε το εικονίδιό σου", "chooseanswer": "Διάλεξε μία απάντηση", "classic": "Αμέσως μόλις το πιόνι φτάσει στο κεφάλι", "close": "Κλείσιμο", "cols": "Στήλες", "complete": "Έφτασες στο τέρμα!", "controls": "Ξεκινάς από το 1. Αν σταματήσεις στη βάση μιας σκάλας, ανεβαίνεις. Κάθε σωστή απάντηση δίνει έναν πόντο. Στο όριο ερωτήσεων κερδίζει το πιόνι που έφτασε πιο μακριά. Σε ισοβαθμία μετρούν οι σωστές απαντήσεις.", "correct": "Σωστά! +1", "custom": "Δικό μου ταμπλό", "die": "Ζάρι", "done": "Ο γύρος ολοκληρώθηκε", "draw": "Ισοπαλία", "duellast": "Τελευταία μονομαχία", "duelnew": "Ο επόμενος αντίπαλος θα παίξει με τις ίδιες ερωτήσεις και ζαριές.", "duelplay": "Ο αντίπαλος έχει παίξει. Ολοκλήρωσε τον γύρο για να δεις το αποτέλεσμα.", "duels": "Ολοκληρωμένες μονομαχίες", "duelwait": "Περιμένουμε αντίπαλο. Μπορείς να ξεκινήσεις νέο γύρο.", "emptybank": "Δεν υπάρχουν διαθέσιμες ερωτήσεις. Ζήτησε από τον εκπαιδευτικό να ελέγξει τις κατηγορίες.", "endrule1": "Φτάσε ή πέρασε το τελευταίο τετράγωνο.", "endrule2": "Πέρασε το τελευταίο τετράγωνο (mod_game).", "failed": "Η ενημέρωση απέτυχε. Με την επανασύνδεση θα επανέλθει η αποθηκευμένη πρόοδός σου.", "finish": "Τερματισμός", "finished": "Ολοκληρωμένοι γύροι", "foundtotal": "Σωστές απαντήσεις", "from": "Από", "gift": "Λήψη GIFT", "glossary": "Ερωτήσεις από γλωσσάρι", "glossaryhelp": "Κατέβασε τους εγκεκριμένους ορισμούς κειμένου ως ερωτήσεις σύντομης απάντησης. Έλεγξε το αρχείο, εισήγαγέ το σε κατηγορία ερωτήσεων του Moodle και επίλεξε αυτή την κατηγορία για το παιχνίδι.", "go": "Πάμε", "goal": "Τέρμα", "goalrule": "Κανόνας τερματισμού", "grouprounds": "Γύροι που ξεκίνησαν", "groupseats": "Παίκτες ανά οθόνη", "help": "Οδηγίες", "helpkeys": "Ο πρώτος παίκτης χρησιμοποιεί W/S και Enter ή την επάνω σειρά αριθμών. Ο δεύτερος χρησιμοποιεί τα βέλη και Num Enter ή το αριθμητικό πληκτρολόγιο. Στη σύντομη απάντηση διάλεξε το πεδίο, γράψε και πάτησε Enter.", "hinttext": "Γράψε την απάντησή σου", "how": "Απάντησε σωστά και προχώρησε όσες θέσεις δείχνει το ζάρι.", "insets": "Περιθώρια σε ποσοστό", "intro_aduel": "Δύο παίκτες παίζουν σε διαφορετικό χρόνο με ίδιες ερωτήσεις και ζαριές. Μετρά πρώτα η θέση, μετά οι λιγότερες κινήσεις και τέλος οι περισσότερες σωστές απαντήσεις.", "intro_alone": "Οδήγησε το πιόνι σου στον τερματισμό με τον ρυθμό σου. Κάθε κίνηση αποθηκεύεται.", "intro_cooperative": "Απαντούν όλοι. Το κοινό πιόνι προχωρά όταν απαντήσουν σωστά περισσότεροι από τους μισούς παίκτες.", "intro_split": "Παίξτε ανεξάρτητα στην ίδια οθόνη. Κάθε παίκτης έχει δικό του ταμπλό και σκορ.", "intro_splitrace": "Αγωνιστείτε με ένα πιόνι ο καθένας. Όλοι έχετε την ίδια ερώτηση και ζαριά. Η λύση εμφανίζεται αφού απαντήσετε όλοι.", "intro_splitrelay": "Παίξτε με ένα κοινό πιόνι. Μετά από κάθε ερώτηση η σειρά περνά στον επόμενο παίκτη.", "intro_splitteamrace": "Οι μονές θέσεις παίζουν εναντίον των ζυγών. Σε κάθε ερώτηση απαντά ένα μέλος κάθε ομάδας με κοινή ζαριά.", "ladder": "Σκάλα", "legacy": "Σε λάθος απάντηση πάνω στο κεφάλι (mod_game)", "limit": "Μέγιστος αριθμός ερωτήσεων ανά γύρο", "limitreached": "Συμπληρώθηκε το όριο ερωτήσεων", "links": "Σκάλες και φίδια", "loading": "Ετοιμάζεται το ταμπλό…", "lost": "Κέρδισε ο αντίπαλος", "miss": "Λάθος", "mistakes": "Λανθασμένες απαντήσεις", "mode_aduel": "Φιδάκι – ADuel", "mode_alone": "Φιδάκι – Alone", "mode_cooperative": "Φιδάκι – Cooperative", "mode_split": "Φιδάκι – Split", "mode_splitrace": "Φιδάκι – SplitRace", "mode_splitrelay": "Φιδάκι – SplitRelay", "mode_splitteamrace": "Φιδάκι – SplitTeamRace", "move": "Μετακίνηση", "next": "Επόμενη ερώτηση", "nextperiod": "Επόμενη παρτίδα", "nextround": "Νέος γύρος", "nodata": "Δεν υπάρχουν αποτελέσματα ακόμη", "noentries": "Το γλωσσάρι δεν περιέχει κατάλληλα εγκεκριμένα λήμματα κειμένου.", "offline": "Εξάσκηση εκτός σύνδεσης", "offlineexport": "Λήψη αυτόνομου παιχνιδιού HTML", "offlineinfo": "Για ατομική εξάσκηση. Το αρχείο περιέχει τις ερωτήσεις και τις λύσεις. Δεν στέλνει αποτελέσματα στο Moodle. Οι σύντομες απαντήσεις ελέγχονται με βάση τις καταχωρισμένες σωστές απαντήσεις χωρίς χρήση χαρακτήρων μπαλαντέρ.", "offlinenote": "Ατομική εξάσκηση · Χωρίς αποστολή βαθμών στο Moodle", "open": "Άνοιγμα παιχνιδιού", "pad": "Ένα χειριστήριο ανά θέση. Μετακινήσου με τον μοχλό ή τον σταυρό, επίλεξε με A και ξεκίνησε με Start. Για τις σύντομες απαντήσεις χρειάζεται πληκτρολόγιο.", "palette": "Χρώματα", "passhint": "Μία ακόμη σωστή απάντηση για να τερματίσεις!", "pendingduels": "Προκλήσεις χωρίς αντίπαλο", "period": "Παρτίδα", "periodpoints": "Πόντοι παρτίδας", "place": "Θέση γύρου", "placement": "Θέση ερώτησης", "player": "Παίκτης", "players": "Παίκτες", "pluginname": "Φιδάκι", "point": "Πόντος", "position": "Θέση", "preview": "Προεπισκόπηση ερωτήσεων και λύσεων", "previewboard": "Προεπισκόπηση ταμπλό", "previewhelp": "Έλεγξε τις εκφωνήσεις και τις σωστές απαντήσεις πριν από την έναρξη.", "previousperiod": "Προηγούμενη παρτίδα", "privacy:metadata:board": "Πρόοδος ανά θέση σε κοινή συσκευή.", "privacy:metadata:board:attemptkey": "Ιδιωτικό αναγνωριστικό υποβολής κινήσεων.", "privacy:metadata:board:auserid": "Αναγνωριστικό θέσης στη δραστηριότητα.", "privacy:metadata:board:grade": "Πόντοι για σωστές απαντήσεις.", "privacy:metadata:board:id": "Αναγνωριστικό εγγραφής γύρου.", "privacy:metadata:board:layout": "Εκδόσεις ερωτήσεων, ιδιωτική τιμή τυχαιοποίησης, αποτέλεσμα απάντησης, επιλεγμένη επιλογή και τελευταία κίνηση. Το πληκτρολογημένο κείμενο δεν αποθηκεύεται.", "privacy:metadata:board:mistakes": "Πλήθος λανθασμένων απαντήσεων.", "privacy:metadata:board:mmogameid": "Αναγνωριστικό δραστηριότητας.", "privacy:metadata:board:numattempt": "Αύξων αριθμός γύρου.", "privacy:metadata:board:numgame": "Αριθμός παρτίδας.", "privacy:metadata:board:revision": "Μετρητής αποθηκευμένων κινήσεων.", "privacy:metadata:board:roundid": "Σύνδεση των συμμετεχόντων στον ίδιο γύρο ή μονομαχία.", "privacy:metadata:board:square": "Τρέχουσα θέση πιονιού.", "privacy:metadata:board:steps": "Πλήθος ερωτήσεων που ολοκληρώθηκαν στο ταμπλό.", "privacy:metadata:board:timeanswer": "Ώρα ολοκλήρωσης του γύρου.", "privacy:metadata:board:timestart": "Ώρα έναρξης του γύρου.", "question": "Ερώτηση", "rank": "Θέση", "reach": "Στόχος το τετράγωνο", "ready": "Οι απαντήσεις καταχωρίστηκαν", "remove": "Αφαίρεση αποθηκευμένης εικόνας και αυτόματη σχεδίαση", "results": "Αποτελέσματα", "retry": "Επανασύνδεση", "risk": "Είσαι στο κεφάλι φιδιού! Απάντησε σωστά για να μην κατέβεις.", "rows": "Γραμμές", "rule1": "Αν φτάσεις στο κεφάλι φιδιού, απάντησε σωστά στην επόμενη ερώτηση για να ξεφύγεις. Αν κάνεις λάθος, κατεβαίνεις στην ουρά.", "rule2": "Αν φτάσεις στο κεφάλι φιδιού, κατεβαίνεις αμέσως στην ουρά. Σε λάθος απάντηση μένεις στη θέση σου.", "rules": "Πότε κατεβαίνει το πιόνι από το φίδι", "score": "Πόντοι", "seats": "Αρχικός αριθμός παικτών ανά συσκευή", "shared": "Κοινό πιόνι", "snake": "Φίδι", "solution": "Σωστή απάντηση", "sourcehelp": "Χρησιμοποίησε ερωτήσεις κειμένου από την τράπεζα του Moodle. Επιτρέπονται πολλαπλής επιλογής με μία σωστή απάντηση και 2–8 επιλογές, σωστό/λάθος και σύντομη απάντηση με τουλάχιστον μία συγκεκριμένη λύση που βαθμολογείται με 100%. Για αλλαγή κανόνων μετά την έναρξη χρειάζεται νέα δραστηριότητα.", "stale": "Η πρόοδος ενημερώθηκε.", "start": "Παιχνίδι", "state0": "Αναμονή", "state1": "Σε εξέλιξη", "state2": "Εμφάνιση αποτελεσμάτων", "stay": "Μένεις εδώ", "step": "Κινήσεις", "submit": "Έλεγχος", "teacherempty": "Επίλεξε κατηγορία με τουλάχιστον μία κατάλληλη ερώτηση.", "team": "Ομάδα", "teama": "Ομάδα Α", "teamb": "Ομάδα Β", "teamscore": "Πόντοι ομάδας", "teamseats": "Σύνολο παικτών στις δύο ομάδες", "to": "Προς", "turn": "Σειρά έχει", "turnwait": "Περίμενε τη σειρά σου.", "unlimited": "Μέχρι τον τερματισμό", "upload": "Προαιρετική εικόνα ταμπλό (JPEG ή PNG, έως 2 MB)", "wait": "Περιμένουμε τον εκπαιδευτικό να ξεκινήσει το παιχνίδι…", "waiting": "Η απάντηση καταχωρίστηκε. Περιμένουμε τους υπόλοιπους…", "winner": "Νικητής", "won": "Κέρδισες"}, "en": {"above": "Question above the board", "accuracy": "Accuracy", "again": "Play again", "answer": "Your answer", "attempts": "Boards started", "auto": "Side by side when space permits", "available": "Playable questions", "background": "Board", "below": "Question below the board", "board": "Round", "board1": "8 × 8 · Original · 4 snakes and 4 ladders", "board2": "6 × 6 · Original · 3 snakes and 3 ladders", "board3": "8 × 8 · Green · 4 snakes and 4 ladders", "board4": "6 × 6 · Green · 3 snakes and 3 ladders", "boardhelp": "Choose 3–12 rows and columns. Start at the bottom left. Enter the lower square first for every link. L2-9 climbs from 2 to 9 and S4-11 slides from 11 to 4. Use each endpoint once. Separate links with commas or leave the field empty. Without an image the game draws the board. A supplied image must already show all numbers and links. Margins are percentages from 0 to 30 in the order left, top, right, bottom.", "boardlabel": "Game board", "choose": "Pick your avatar", "chooseanswer": "Choose one answer", "classic": "As soon as the pawn lands on the head", "close": "Close", "cols": "Columns", "complete": "You reached the finish!", "controls": "Start on square 1. Climb a ladder when you land at its foot. Each correct answer earns one point. If a question limit ends a race, the farthest pawn wins. Ties are settled by correct answers.", "correct": "Correct! +1", "custom": "Custom board", "die": "Die", "done": "Round complete", "draw": "Draw", "duellast": "Last duel", "duelnew": "The next opponent will play the same questions and rolls.", "duelplay": "Your opponent has played. Finish to see the result.", "duels": "Completed duels", "duelwait": "Waiting for an opponent. You can start another round.", "emptybank": "No playable questions yet. Ask the teacher to check the selected categories.", "endrule1": "Reach or pass the last square.", "endrule2": "Pass the last square (mod_game).", "failed": "Could not refresh the game. Your saved progress will be restored when you reconnect.", "finish": "Finished", "finished": "Completed rounds", "foundtotal": "Correct answers", "from": "From", "gift": "Download GIFT", "glossary": "Questions from a glossary", "glossaryhelp": "Download approved text definitions as short-answer questions. Check the file, then import it into a Moodle question category and select that category for this game.", "go": "Go", "goal": "Finish", "goalrule": "How to finish", "grouprounds": "Rounds started", "groupseats": "Players per screen", "help": "How to play", "helpkeys": "Player 1 uses W/S and Enter or the number row. Player 2 uses the arrows and Num Enter or the numeric keypad. For a short answer, select the input, type and press Enter.", "hinttext": "Type your answer", "how": "Answer correctly to move as many squares as the die shows.", "insets": "Margins in percent", "intro_aduel": "Two players face the same questions and rolls at different times. The farthest pawn wins, then fewer turns, then more correct answers.", "intro_alone": "Move your pawn to the finish at your own pace. The game saves each turn.", "intro_cooperative": "Everyone answers. Move the shared pawn when more than half of the players answer correctly.", "intro_split": "Play independently on the same screen. Each player has a separate board and score.", "intro_splitrace": "Race with one pawn each. Everyone gets the same question and roll. Feedback appears after all players answer.", "intro_splitrelay": "Take turns moving one pawn. The next player takes over after every question.", "intro_splitteamrace": "Odd seats against even seats. One member of each team answers per turn. The two teams share the same question and roll.", "ladder": "Ladder", "legacy": "On a wrong answer at the head (mod_game)", "limit": "Maximum questions per round", "limitreached": "Question limit reached", "links": "Ladders and snakes", "loading": "Setting up the board…", "lost": "Your opponent won", "miss": "Incorrect", "mistakes": "Wrong answers", "mode_aduel": "Snakes and Ladders – ADuel", "mode_alone": "Snakes and Ladders – Alone", "mode_cooperative": "Snakes and Ladders – Cooperative", "mode_split": "Snakes and Ladders – Split", "mode_splitrace": "Snakes and Ladders – SplitRace", "mode_splitrelay": "Snakes and Ladders – SplitRelay", "mode_splitteamrace": "Snakes and Ladders – SplitTeamRace", "move": "Move", "next": "Next question", "nextperiod": "Next period", "nextround": "New round", "nodata": "No results yet", "noentries": "This glossary contains no suitable approved text entries.", "offline": "Offline practice", "offlineexport": "Download a standalone HTML game", "offlineinfo": "For individual practice. The file includes the questions and solutions. It does not send results to Moodle. Short answers use the listed full-credit answers without pattern matching.", "offlinenote": "Solo practice · No grades sent to Moodle", "open": "Open the game", "pad": "One gamepad per seat. Use the stick or D-pad to move, A to select and Start to play. Text answers need a keyboard.", "palette": "Colours", "passhint": "One more correct answer to finish!", "pendingduels": "Unmatched challenges", "period": "Period", "periodpoints": "Period points", "place": "Round rank", "placement": "Question position", "player": "Player", "players": "Players", "pluginname": "Snakes and Ladders", "point": "Point", "position": "Square", "preview": "Preview questions and solutions", "previewboard": "Preview the board", "previewhelp": "Check the text and the full-credit answers before starting.", "previousperiod": "Previous period", "privacy:metadata:board": "Progress for an individual seat on a shared device.", "privacy:metadata:board:attemptkey": "Private identifier for submitting moves.", "privacy:metadata:board:auserid": "Activity seat identifier.", "privacy:metadata:board:grade": "Points for correct answers.", "privacy:metadata:board:id": "Board record identifier.", "privacy:metadata:board:layout": "Versioned question references, private random seed, current answer outcome, selected option and last move. Typed answers are not stored.", "privacy:metadata:board:mistakes": "Number of incorrect answers.", "privacy:metadata:board:mmogameid": "Activity identifier.", "privacy:metadata:board:numattempt": "Round number.", "privacy:metadata:board:numgame": "Period number.", "privacy:metadata:board:revision": "Saved move counter.", "privacy:metadata:board:roundid": "Link between members of a round or duel.", "privacy:metadata:board:square": "Current pawn position.", "privacy:metadata:board:steps": "Number of resolved questions on the board.", "privacy:metadata:board:timeanswer": "Time of round completion.", "privacy:metadata:board:timestart": "Time the round began.", "question": "Question", "rank": "Rank", "reach": "Reach square", "ready": "Answers recorded", "remove": "Remove the saved image and draw the board", "results": "Results", "retry": "Reconnect", "risk": "Snake ahead! Answer correctly to avoid sliding down.", "rows": "Rows", "rule1": "If you land on a snake’s head, answer the next question correctly to escape. A mistake sends you down to the tail.", "rule2": "Landing on a snake’s head sends you straight down to the tail. A wrong answer leaves you on your square.", "rules": "When to slide down a snake", "score": "Points", "seats": "Default players on this device", "shared": "Shared pawn", "snake": "Snake", "solution": "Correct answer", "sourcehelp": "Use text questions from the Moodle question bank. Choose single-answer multiple choice with 2–8 options, true/false or short answer with at least one literal full-credit answer. Select a new activity to change board rules after play starts.", "stale": "Progress updated.", "start": "Play", "state0": "Waiting", "state1": "Playing", "state2": "Show results", "stay": "Stay here", "step": "Turns", "submit": "Check", "teacherempty": "Select a category with at least one playable question.", "team": "Team", "teama": "Team A", "teamb": "Team B", "teamscore": "Team points", "teamseats": "Players across both teams", "to": "To", "turn": "Your turn", "turnwait": "Wait for your turn.", "unlimited": "Until the finish", "upload": "Optional board image (JPEG or PNG, up to 2 MB)", "wait": "Waiting for the teacher to start the game…", "waiting": "Answer recorded. Waiting for the others…", "winner": "Winner", "won": "You won"}};
    const t = key => (translations[document.documentElement.lang.toLowerCase().split('-')[0]] || translations.en)[key] || translations.en[key] || key;
    const ns = 'http://www.w3.org/2000/svg';
    const modes = {split: 'Split', alone: 'Alone', aduel: 'ADuel', splitrace: 'SplitRace',
        cooperative: 'Cooperative', splitrelay: 'SplitRelay', splitteamrace: 'SplitTeamRace'};
    const accents = ['#006f68', '#6943ab', '#ac4230', '#235ba6', '#a03468', '#576c20', '#90510c', '#146078', '#475569'];
    const label = i => t('player') + ' ' + (i + 1);
    const avatarUrl = path => (window.MMOGAME.pluginUrl || '') + 'assets/avatars/' + path;

    // Question and translation text never enter the HTML parser.
    const add = (parent, tag, css, text) => {
        const el = document.createElement(tag);
        el.className = css;
        if (text !== undefined) {
            el.textContent = text;
        }
        parent.append(el);
        return el;
    };
    const button = (parent, css, text, callback) => {
        const el = add(parent, 'button', css, text);
        el.type = 'button';
        el.addEventListener('click', callback);
        return el;
    };
    const icon = (parent, path) => {
        const svg = document.createElementNS(ns, 'svg');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('aria-hidden', 'true');
        svg.setAttribute('class', 'snk-icon');
        const line = document.createElementNS(ns, 'path');
        line.setAttribute('d', path);
        svg.append(line);
        parent.prepend(svg);
    };
    const avatar = (parent, path) => {
        const img = add(parent, 'img', 'snk-avatar');
        img.alt = '';
        if (path) img.src = avatarUrl(path); else img.hidden = true;
        return img;
    };
    const colours = raw => raw.split(',').map(Number).filter(n => n >= 0 && n <= 0xffffff)
        .map(n => '#' + n.toString(16).padStart(6, '0'));
    const {drawMap, drawDie, drawPawns} = Board.create(add, t);
    class MmoGame_Snakes {
        /** WordPress admission uses per-seat credentials and a browser GUID. */
        async gateOpen(id, pin, kind, user, params) {
            this.mode = this.wrapper.dataset.mode;
            if (!Object.hasOwn(modes,this.mode)) throw new Error('Invalid Snakes mode');
            this.settings = JSON.parse(this.wrapper.dataset.snakesSettings || '{}');
            this.maxSeats = this.mode === 'split' ? 9 : this.settings.seats;
            this.mmogameid = id;
            this.abort = new AbortController();
            this.dead = false;
            const key = 'olg:snakes:guid';
            try { this.guid = window.localStorage.getItem(key); } catch {}
            if (!/^[a-f0-9]{32}$/.test(this.guid || '')) {
                this.guid = Array.from(window.crypto.getRandomValues(new Uint8Array(16)), x => x.toString(16).padStart(2, '0')).join('');
                try { window.localStorage.setItem(key, this.guid); } catch {}
            }
            this.countAll = this.maxSeats === 1 ? 1 : (this.settings.seats || (this.mode === 'splitteamrace' ? 4 : 2));
            this.queue = Promise.resolve();
            this.pads = [];
            this.padSeats = new Map();
            this.root = add(this.body, 'main', 'snk-app');
            
            this.root.dataset.mode = this.mode;
            this.root.dataset.layout = this.settings.placement || 0;
            const header = add(this.root, 'header', 'snk-header');
            const brand = add(header, 'div', 'snk-brand');
            const mark = add(brand, 'span', 'snk-mark');
            icon(mark, 'M4 20L12 3M12 21L20 4M6 16L14 17M8 11L16 12M10 6L18 7');
            add(brand, 'strong', '', t('pluginname'));
            add(brand, 'span', 'snk-split', modes[this.mode]);
            add(header, 'span', 'snk-instruction', t('how'));
            const help = button(header, 'snk-help', t('help'), () => this.help.showModal());
            icon(help, 'M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0ZM9 9a3 3 0 1 1 4.5 2.6Q12 12.4 12 14M12 17v.1');
            button(header, 'snk-help', t('close'), () => this.wrapper.querySelector('.mmogame-close').click());
            this.stage = add(this.root, 'div', 'snk-stage');
            this.help = add(this.root, 'dialog', 'snk-dialog');
            this.help.setAttribute('aria-label', t('help'));
            this.help.addEventListener('close', () => {
                if (this.phase === 'playing') {
                    const selector = '.snk-answer:enabled, .snk-next, .snk-input';
                    const active = this.stage.querySelector(selector);
                    active?.focus({preventScroll: true});
                }
            });
            add(this.help, 'h2', '', t('help'));
            if (this.mode !== 'split') {
                add(this.help, 'p', 'snk-rule', t('intro_' + this.mode));
            }
            for (const key of ['how', 'rule' + (this.settings.rules || 1), 'endrule' + (this.settings.goalrule || 1), 'controls', 'helpkeys', 'pad']) {
                add(this.help, 'p', '', t(key));
            }
            button(this.help, 'snk-primary', t('close'), () => this.help.close());
            this.notice('loading');
            this.keyListener = event => this.keyDown(event);
            document.addEventListener('keydown', this.keyListener);
            if (navigator.getGamepads) {
                this.watchPads();
            }
            try {
                await this.gateSendStartSessions();
            } catch {
                this.failed();
            }
        }

        /** Render station status without retaining live controls from a previous period. */
        notice(key) {
            this.phase = key;
            this.stage.replaceChildren();
            const box = add(this.stage, 'section', 'snk-notice');
            add(box, 'h2', '', t(key)).setAttribute('role', 'status');
            return box;
        }

        failed() {
            clearTimeout(this.timer);
            const box = this.notice('failed');
            button(box, 'snk-primary', t('retry'), () => window.location.reload());
        }

        /** WordPress REST transport; never send a client-computed score. */
        async request(methodname, args) {
            const response = await window.fetch(this.wrapper.dataset.snakesUrl, {
                method: 'POST', credentials: 'same-origin', signal: this.abort.signal,
                headers: {'Content-Type': 'application/json', 'X-WP-Nonce': this.wrapper.dataset.nonce || ''},
                body: JSON.stringify({id: this.mmogameid, ...args})
            });
            if (!response.ok) throw new Error('network');
            const value = (await response.json()).data;
            if (!value || value.errorcode) throw new Error(value?.errorcode || 'network');
            return value;
        }

        async gateSendStartSessions() {
            if (this.dead) return;
            this.notice('loading');
            try {
                const info = await this.request('admission', {
                    action: 'admit', session: this.mmogameSession, guid: this.guid,
                    count: this.countAll
                });
                if (this.dead) return;
                if (info.mode !== this.mode || !info.settings || Object.keys(info.settings).some(k => info.settings[k] !== this.settings[k])) {
                    throw new Error('settings_changed');
                }
                if (!Array.isArray(info.sessionkeys) || info.sessionkeys.length !== this.countAll ||
                    !info.sessionkeys.every(key => /^[a-f0-9]{64}$/.test(key))) {
                    throw new Error('sessions');
                }
                this.keys = info.sessionkeys;
                this.players = Array.from({length: this.countAll}, (_, i) => ({
                    i, paths: info.avatars.map(a => a.path), ids: info.avatars.map(a => a.id),
                    choice: 0, accent: accents[i], cursor: 0
                }));
                this.colours = [['#006f68','#f4be60'],['#6943ab','#debaff'],['#235ba6','#98c4ff']];
                this.lobby();
            } catch {
                if (!this.dead) this.failed();
            }
        }

        dispose() {
            this.dead = true;
            clearTimeout(this.timer);
            this.abort?.abort();
            document.removeEventListener('keydown', this.keyListener);
        }

        panels(parent) {
            const panels = add(parent, 'div', 'snk-panels');
            panels.dataset.seats = this.countAll;
            if (this.phase === 'playing' && this.countAll >= 5) {
                panels.classList.add('snk-many');
            }
            return panels;
        }

        lobby() {
            this.phase = 'lobby';
            this.stage.replaceChildren();
            const intro = add(this.stage, 'div', 'snk-intro');
            add(intro, 'h1', '', t('choose'));
            if (this.mode !== 'split') {
                add(intro, 'div', 'snk-explain', t('intro_' + this.mode));
            }
            const group = add(intro, 'div', 'snk-count');
            add(group, 'span', '', t('players'));
            if (this.mode !== 'split') {
                add(group, 'b', '', this.countAll);
                group.classList.add('snk-fixed');
            }
            for (let n = 1; this.mode === 'split' && n <= this.maxSeats; n++) {
                const pick = button(group, '', n, () => {
                    if (n !== this.countAll) {
                        this.countAll = n;
                        this.root.scrollTop = 0;
                        this.gateSendStartSessions();
                    }
                });
                pick.setAttribute('aria-pressed', n === this.countAll);
            }
            const panels = this.panels(this.stage);
            this.players.forEach(p => {
                const card = add(panels, 'section', 'snk-card snk-picker');
                card.style.setProperty('--accent', p.accent);
                add(card, 'h2', '', label(p.i) + (this.mode === 'splitteamrace' ? ' · ' + this.teamName(p.i % 2) : ''));
                const choices = add(card, 'div', 'snk-choices');
                p.buttons = p.paths.map((path, index) => {
                    const b = button(choices, '', '', () => this.pick(p, index));
                    b.setAttribute('aria-label', label(p.i) + ' · ' + (index + 1));
                    avatar(b, path);
                    return b;
                });
                this.pick(p, 0);
                if (this.colours.length) {
                    const bar = add(card, 'div', 'snk-palettes');
                    add(bar, 'span', '', t('palette'));
                    const sets = [[accents[p.i]], ...this.colours];
                    sets.forEach((set, index) => {
                        const b = button(bar, '', '', () => {
                            // Darken bright palette swatches for white text and focus rings.
                            const value = 'color-mix(in srgb, ' + set[0] + ' 60%, #102139)';
                            p.accent = index ? value : accents[p.i];
                            card.style.setProperty('--accent', p.accent);
                            bar.querySelector('[aria-pressed="true"]').setAttribute('aria-pressed', false);
                            b.setAttribute('aria-pressed', true);
                        });
                        b.setAttribute('aria-label', t('palette') + ' ' + (index + 1));
                        b.setAttribute('aria-pressed', index === 0);
                        set.slice(0, 4).forEach(color => {
                            add(b, 'span', '').style.backgroundColor = color;
                        });
                    });
                }
            });
            button(this.stage, 'snk-primary snk-start', t('start') + '  →', () => this.start());
        }

        pick(p, index) {
            p.choice = index;
            p.buttons.forEach((el, i) => el.setAttribute('aria-pressed', i === index));
        }

        start() {
            if (this.phase !== 'lobby') {
                return;
            }
            this.root.scrollTop = 0;
            this.notice('loading');
            this.transmit('open');
        }

        /** Serialize station writes and retain each original key and revision while it waits. */
        transmit(action, p, data = {}) {
            const args = {action, sessionkeys: this.keys, ...data};
            if (p) {
                if (p.pending || this.phase !== 'playing') {
                    return;
                }
                Object.assign(args, {seat: p.i, attemptkey: p.board.key, revision: p.board.revision});
                p.pending = true;
                p.panel?.setAttribute('aria-busy', 'true');
            } else if (action === 'open' && this.players.every(person => person.ids.length)) {
                args.avatarids = this.players.map(person => person.ids[person.choice]);
            }
            clearTimeout(this.timer);
            const job = this.queue.then(async() => {
                if (this.dead || this.phase === 'failed' || (p && (this.phase !== 'playing' || p.board.key !== args.attemptkey ||
                        p.board.revision !== args.revision))) {
                    if (p) {
                        p.pending = false;
                        p.panel?.removeAttribute('aria-busy');
                    }
                    return;
                }
                const res = await this.request('play', args);
                if (this.dead) return;
                if (res.mode !== this.mode || !res.settings || Object.keys(res.settings).some(k => res.settings[k] !== this.settings[k])) throw new Error('settings_changed');
                if (p) {
                    p.pending = false;
                }
                this.receive(res, action);
            }).catch(() => { if (!this.dead) this.failed(); });
            this.queue = job;
            job.then(() => {
                if (!this.dead && this.queue === job && this.phase !== 'failed') {
                    this.timer = setTimeout(() => this.transmit(this.phase === 'emptybank' ? 'open' : 'sync'), 5000);
                }
            });
        }

        receive(res, action) {
            const changed = this.period !== res.period;
            this.period = res.period;
            this.grades = res.grades;
            if (res.state !== 1) {
                const phase = res.state === 2 ? 'results' : 'wait';
                if (changed || phase !== this.phase || JSON.stringify(res.grades) !== this.lastGrades) {
                    this.lastGrades = JSON.stringify(res.grades);
                    const box = this.notice(phase);
                    this.players.forEach(p => {
                        p.pending = false;
                        const line = add(box, 'div', 'snk-scoreline');
                        avatar(line, p.paths[p.choice]);
                        add(line, 'strong', '', label(p.i));
                        add(line, 'span', '', t('periodpoints') + ' ' + res.grades[p.i]);
                    });
                    this.duelbox = add(box, 'div', 'snk-duel');
                }
            } else if (res.feedback === 'emptybank') {
                this.notice('emptybank');
                return;
            } else if ((changed || this.phase !== 'playing') && action !== 'open') {
                this.notice('loading');
                this.transmit('open');
                return;
            } else {
                if (res.boards.length !== this.countAll) {
                    this.notice('loading');
                    this.transmit('open');
                    return;
                }
                const fresh = this.phase !== 'playing' || changed || action === 'open';
                if (fresh) {
                    this.phase = 'playing';
                    this.stage.replaceChildren();
                    this.duelbox = add(this.stage, 'div', 'snk-duel');
                    this.grid = this.panels(this.stage);
                    this.grid.dataset.seats = this.mode === 'split' ? this.countAll : 1;
                    this.players.forEach(p => {
                        p.pending = false;
                        p.panel = null;
                    });
                    this.grid.classList.add('snk-games');
                }
                this.map = res.map;
                const updates = new Set();
                for (const board of res.boards) {
                    const p = this.players[board.seat];
                    if (fresh || p.board?.key !== board.key || p.board?.revision !== board.revision) updates.add(board.seat);
                    if (p.board?.key !== board.key || p.board?.step !== board.step || board.review || board.locked) {
                        p.cursor = 0;
                        p.draft = '';
                    }
                    p.board = board;
                }
                if (this.mode === 'split') {
                    res.boards.filter(b => updates.has(b.seat)).forEach(b => this.render([this.players[b.seat]], action));
                } else if (updates.size) {
                    this.render(this.players, action);
                }
                if (['stale', 'turnwait'].includes(res.feedback)) {
                    const note = add(this.stage, 'div', 'snk-toast', t(res.feedback));
                    note.setAttribute('role', 'status');
                    setTimeout(() => note.remove(), 3200);
                }
            }
            if (res.duel && this.duelbox) {
                this.duelbox.replaceChildren();
                if (res.duel.outcome) {
                    const side = side => t('position') + ' ' + side.square + ' · ' + t('step') + ' ' + side.steps +
                        ' · ' + t('score') + ' ' + side.score;
                    add(this.duelbox, 'strong', '', t('duellast') + ' ' + res.duel.number + ' · ' + t(res.duel.outcome));
                    add(this.duelbox, 'span', '', side(res.duel.mine) + '  /  ' + side(res.duel.rival));
                }
                if (res.duel.status) {
                    add(this.duelbox, 'span', '', t(res.duel.status));
                }
            }
        }

        teamName(index) {
            return t(this.mode === 'splitteamrace' ? (index ? 'teamb' : 'teama') : 'team');
        }

        /** One numbered pawn per side. Seats retain separate names, credentials and scores. */
        groups(players) {
            const teams = new Map();
            players.forEach(p => {
                const index = p.board.group;
                const team = ['cooperative', 'splitrelay', 'splitteamrace'].includes(this.mode);
                if (!teams.has(index)) {
                    teams.set(index, {board: p.board, members: [], colour: p.accent,
                        marker: team ? (index ? 'B' : 'A') : String(p.i + 1),
                        name: team ? this.teamName(index) : label(p.i)});
                }
                teams.get(index).members.push(p);
            });
            return [...teams.values()];
        }

        render(players, action) {
            const owner = players[0];
            const b = owner.board;
            const groups = this.groups(players);
            const old = owner.panel;
            const focused = old?.contains(document.activeElement) ? document.activeElement.dataset.seat : null;
            const panel = add(this.grid, 'section', 'snk-card snk-game');
            if (old?.isConnected) {
                old.replaceWith(panel);
            }
            panel.style.setProperty('--accent', owner.accent);
            panel.setAttribute('aria-label', groups.map(g => g.name).join(' · '));
            if (this.mode === 'split' && players.length === 1) {
                panel.dataset.mmogameMultiSeat = String(owner.i);
                panel.addEventListener('mmogame-multi-key', event => this.keyDown(event, owner.i));
            }
            for (const p of players) {
                p.panel = panel;
                p.options = [];
                p.input = null;
            }
            const bar = add(panel, 'div', 'snk-bar');
            const left = add(bar, 'div', 'snk-caption');
            if (players.length === 1) {
                avatar(left, owner.paths[owner.choice]);
                add(left, 'strong', '', label(owner.i));
            }
            add(left, 'span', 'snk-round', t('board') + ' ' + b.number);
            const stats = add(bar, 'div', 'snk-stats');
            const points = players.reduce((sum, p) => sum + p.board.score, 0);
            const attempts = points + players.reduce((sum, p) => sum + p.board.mistakes, 0);
            const stat = (name, value) => {
                const el = add(stats, 'span', '', t(name));
                add(el, 'b', '', value);
            };
            if (groups.length === 1) {
                stat('position', b.square + ' / ' + this.map.end);
                stat('score', points);
                stat('accuracy', attempts ? Math.round(points * 100 / attempts) + '%' : '–');
            } else {
                stat('goal', this.map.end);
            }
            const layout = add(panel, 'div', 'snk-layout');
            const side = add(layout, 'div', 'snk-side');
            const picture = add(side, 'div', 'snk-picture');
            picture.setAttribute('role', 'img');
            picture.setAttribute('aria-label', t('boardlabel') + ' ' + this.map.cols + ' × ' + this.map.rows +
                '. ' + groups.map(g => g.name + ' ' + g.board.square).join(', ') + '. ' + this.map.links);
            if (this.map.art || this.settings.picture) {
                const img = add(picture, 'img', 'snk-map');
                img.alt = '';
                img.draggable = false;
                const suffix = this.map.art === 1 ? '' : this.map.art;
                img.src = this.map.art ? (window.MMOGAME.pluginUrl || '') + 'type/snakes/pix/fidaki' + suffix + '.jpg' :
                    'data:image/jpeg;base64,' + this.settings.picture;
            } else {
                drawMap(picture, this.map);
            }
            const layer = add(picture, 'div', 'snk-layer');
            const [x, y, right, bottom] = this.map.insets;
            layer.style.inset = [y, right, bottom, x].map(n => n + '%').join(' ');
            drawPawns(layer, this.map, groups, action === 'answer' && b.review);
            const summaries = add(side, 'div', 'snk-summaries');
            groups.forEach(g => {
                const line = add(summaries, 'div', 'snk-sideinfo');
                line.style.setProperty('--accent', g.colour);
                add(line, 'b', 'snk-dot', g.marker);
                add(line, 'strong', '', g.name);
                if (groups.length > 1 || g.members.length > 1) {
                    const total = g.members.reduce((v, p) => v + p.board.score, 0);
                    add(line, 'span', '', t('position') + ' ' + g.board.square + ' · ' + t('score') + ' ' + total);
                } else {
                    add(line, 'span', '', t('periodpoints') + ' ' + this.grades[owner.i]);
                }
                if (this.settings.goalrule === 2 && g.board.square === this.map.end && !b.complete) {
                    add(line, 'span', 'snk-alert', t('passhint'));
                }
                if (g.board.move) {
                    const m = g.board.move;
                    const path = [m.from, m.land, m.to].filter((n, i, a) => !i || n !== a[i - 1]);
                    add(line, 'span', 'snk-route', t(m.event) + '  ' + path.join(' → '));
                }
                if (this.settings.rules !== 2 && this.map.snakes[g.board.square] && !b.complete) {
                    add(line, 'span', 'snk-alert', t('risk'));
                }
            });
            const qa = add(layout, 'div', 'snk-qa');
            const title = add(qa, 'div', 'snk-title');
            const count = this.settings.limit ? ' / ' + this.settings.limit : '';
            add(title, 'span', '', t('question') + ' ' + b.step + count);
            const roll = add(title, 'div', 'snk-roll');
            add(roll, 'span', '', t('die') + ' ' + b.die);
            drawDie(roll, b.die);
            add(qa, 'h2', 'snk-prompt', b.question);
            const active = players.filter(p => p.board.active);
            if (b.review) {
                this.review(qa, groups, active, owner);
            } else {
                const compact = active.length >= 3 && b.choices.length > 0;
                if (compact) {
                    const list = add(qa, 'ol', 'snk-options');
                    b.choices.forEach((choice, n) => {
                        const li = add(list, 'li', '');
                        add(li, 'b', 'snk-digit', n + 1);
                        add(li, 'span', '', choice);
                    });
                }
                const lanes = add(qa, 'div', 'snk-lanes');
                lanes.dataset.many = active.length >= 2 ? 'yes' : 'no';
                lanes.classList.toggle('snk-compact', compact);
                active.forEach(p => this.answers(lanes, p, players.length > 1, compact));
            }
            if (focused && !b.review) {
                this.players[Number(focused)]?.input?.focus({preventScroll: true});
            }
            if (this.mode !== 'split' && action !== 'open' && (b.review || action === 'next')) {
                const target = b.review ? panel.querySelector('.snk-next') : panel.querySelector('.snk-prompt');
                target?.scrollIntoView({block: 'nearest', behavior: 'instant'});
            }
        }

        answers(parent, p, showName, compact) {
            const b = p.board;
            const lane = add(parent, 'div', 'snk-lane');
            lane.style.setProperty('--accent', p.accent);
            if (showName) {
                const who = add(lane, 'div', 'snk-who');
                avatar(who, p.paths[p.choice]);
                const team = this.mode === 'splitteamrace' ? this.teamName(b.group) + ' · ' : '';
                add(who, 'strong', '', team + label(p.i));
                add(who, 'span', '', t('score') + ' ' + b.score);
            }
            if (b.locked) {
                add(lane, 'div', 'snk-locked', t('waiting')).setAttribute('role', 'status');
                return;
            }
            if (b.choices.length) {
                const buttons = compact ? add(lane, 'div', 'snk-buttons') : lane;
                p.options = b.choices.map((choice, n) => {
                    const el = button(buttons, 'snk-answer', '', () => this.transmit('answer', p, {choice: n}));
                    const digit = add(el, 'b', 'snk-digit', n + 1);
                    digit.setAttribute('aria-hidden', 'true');
                    if (!compact) {
                        add(el, 'span', '', choice);
                    }
                    el.dataset.seat = p.i;
                    el.setAttribute('aria-label', compact ? label(p.i) + ' · ' + (n + 1) + ' · ' + choice : choice);
                    return el;
                });
            } else {
                const form = add(lane, 'form', 'snk-text');
                const input = add(form, 'input', 'snk-input');
                input.type = 'text';
                input.dataset.seat = p.i;
                input.autocomplete = 'off';
                input.spellcheck = false;
                input.maxLength = 250;
                input.placeholder = t('hinttext');
                input.value = p.draft || '';
                input.setAttribute('aria-label', label(p.i) + ' · ' + t('answer'));
                input.addEventListener('input', () => {
                    p.draft = input.value;
                });
                p.input = input;
                const submit = add(form, 'button', 'snk-primary', t('submit'));
                submit.type = 'submit';
                form.addEventListener('submit', event => {
                    event.preventDefault();
                    if (input.value.trim()) {
                        this.transmit('answer', p, {response: input.value.trim()});
                    } else {
                        input.focus();
                    }
                });
            }
        }

        review(parent, groups, active, owner) {
            const b = owner.board;
            const box = add(parent, 'div', 'snk-review');
            box.setAttribute('role', 'status');
            for (const p of active) {
                const answer = p.board.answer;
                const name = this.countAll > 1 ? label(p.i) + ' · ' : '';
                const row = add(box, 'div', answer.correct ? 'snk-right' : 'snk-wrong');
                add(row, 'strong', '', name + t(answer.correct ? 'correct' : 'miss'));
                if (!answer.correct && answer.choice >= 0) {
                    add(row, 'span', '', p.board.choices[answer.choice]);
                }
                if (!answer.correct && answer.specificfeedback) {
                    add(row, 'p', 'snk-specificfeedback', answer.specificfeedback);
                }
            }
            const solution = add(box, 'div', 'snk-solution', t('solution'));
            add(solution, 'strong', '', b.solution);
            if (b.complete) {
                const winners = groups.filter(g => g.board.place === 1);
                const reached = groups.some(g => g.board.move.finished);
                const result = add(box, 'div', 'snk-finish');
                if (groups.length > 1) {
                    const outcome = winners.length > 1 ? 'draw' : 'winner';
                    add(result, 'strong', '', t(outcome) + ' · ' + winners.map(g => g.name).join(', '));
                }
                add(result, 'span', '', t(reached ? (groups.length > 1 ? 'done' : 'complete') : 'limitreached'));
            }
            button(parent, 'snk-primary snk-next', t(b.complete ? 'nextround' : 'next') + '  →',
                () => this.transmit('next', owner));
        }

        keyDown(e, assignedSeat = null) {
            if (e.ctrlKey || e.metaKey || e.altKey || this.help.open || this.phase !== 'playing' ||
                    e.target.tagName === 'INPUT' || e.target.tagName === 'TEXTAREA') {
                return;
            }
            const key = e.code;
            const right = /^(Numpad|Arrow|ShiftRight)/.test(key);
            const p = this.players[assignedSeat ?? (right && this.countAll > 1 ? 1 : 0)];
            if (!p) {
                return;
            }
            // Native keyboards are assigned explicitly; do not move the browser's
            // common text focus between participants' short-answer fields.
            if (assignedSeat !== null && p.input && !p.pending && p.board.active && !p.board.locked) {
                if (e.key === 'Enter' && p.input.value.trim()) {
                    e.preventDefault();
                    this.transmit('answer', p, {response: p.input.value.trim()});
                } else if (e.key === 'Backspace' || e.key === 'Delete') {
                    e.preventDefault();
                    p.input.value = Array.from(p.input.value).slice(0, -1).join('');
                    p.draft = p.input.value;
                } else if (/^[\p{L}\p{N} ]$/u.test(e.key) && p.input.value.length < p.input.maxLength) {
                    e.preventDefault();
                    p.input.value += e.key;
                    p.draft = p.input.value;
                }
                return;
            }
            const digit = /^(Digit|Numpad)([1-8])$/.exec(key);
            const codes = {KeyW: 8, KeyA: 4, KeyS: 2, KeyD: 6, Enter: 5, ArrowLeft: 4, ArrowRight: 6,
                ArrowUp: 8, ArrowDown: 2, NumpadEnter: 5, ShiftRight: 5};
            const cmd = codes[key];
            if (digit) {
                e.preventDefault();
                if (!e.repeat) {
                    p.options?.[Number(digit[2]) - 1]?.click();
                }
            } else if (cmd !== undefined) {
                if (key === 'Enter' && e.target.tagName === 'BUTTON' && e.target.matches(':focus-visible')) {
                    return;
                }
                e.preventDefault();
                if (!e.repeat || cmd !== 5) {
                    this.command(p, cmd);
                }
            }
        }

        command(p, cmd) {
            if (p.pending || this.help.open) {
                return;
            }
            if (this.phase === 'lobby' && cmd < 10 && p.buttons.length) {
                const delta = [0, -1, 4, 1, -1, 0, 1, -1, -4, 1][cmd];
                this.pick(p, (p.choice + delta + 4 * p.buttons.length) % p.buttons.length);
                return;
            }
            if (this.phase !== 'playing') {
                return;
            }
            if (p.board.review) {
                if (cmd === 5) {
                    p.panel.querySelector('.snk-next')?.click();
                }
                return;
            }
            if (!p.board.active || p.board.locked) {
                return;
            }
            if (p.input) {
                p.input.focus();
            } else if (cmd === 5) {
                p.options[p.cursor]?.click();
            } else if (p.options.length) {
                const delta = [0, -1, 1, 1, -1, 0, 1, -1, -1, 1][cmd];
                p.cursor = (p.cursor + delta + p.options.length) % p.options.length;
                p.options.forEach((el, i) => el.classList.toggle('snk-current', i === p.cursor));
                p.options[p.cursor].scrollIntoView({block: 'nearest'});
            }
        }

        /** One controller per connected position. Repeat motion, never repeat a submission. */
        watchPads() {
            if (this.dead || !this.root.isConnected) {
                return;
            }
            let pads;
            try {
                pads = Array.from(navigator.getGamepads()).filter(Boolean);
            } catch {
                return;
            }
            // Disconnecting one controller must never shift its neighbour to a different player.
            this.padSeats.forEach((seat, index) => {
                if (!pads.some(pad => pad.index === index)) {
                    this.padSeats.delete(index);
                    this.pads[seat] = null;
                }
            });
            pads.forEach(pad => {
                if (!this.padSeats.has(pad.index)) {
                    const occupied = new Set(this.padSeats.values());
                    let seat = 0;
                    while (occupied.has(seat)) {
                        seat++;
                    }
                    this.padSeats.set(pad.index, seat);
                }
                const i = this.padSeats.get(pad.index);
                const p = this.players?.[i];
                if (!p) {
                    return;
                }
                const pressed = n => pad.buttons[n]?.pressed;
                const dx = Number(pressed(15) || pad.axes[0] > .55) - Number(pressed(14) || pad.axes[0] < -.55);
                const dy = Number(pressed(13) || pad.axes[1] > .55) - Number(pressed(12) || pad.axes[1] < -.55);
                let cmd = dx || dy ? 5 + dx - 3 * dy : null;
                if (pressed(0) || pressed(10)) {
                    cmd = 5;
                } else if (pressed(9)) {
                    cmd = 10;
                }
                const last = this.pads[i];
                const repeat = ![5, 10].includes(cmd) && performance.now() > last?.until;
                if (cmd === null) {
                    this.pads[i] = null;
                } else if (cmd !== last?.cmd || repeat) {
                    this.pads[i] = {cmd, until: performance.now() + (cmd === last?.cmd ? 140 : 310)};
                    if (cmd === 10) {
                        this.start();
                    } else {
                        this.command(p, cmd);
                    }
                }
            });
            window.requestAnimationFrame(() => this.watchPads());
        }
    };
    window.MMOGAME.snakes = {MmoGame_Snakes, modes};
})(window, document);

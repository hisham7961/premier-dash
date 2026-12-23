<?php

declare(strict_types=1);

/** Rooms of papers for somebody outside: what the pages say, what the guest is told and what is refused. */
return [
    'not_saved' => 'Nothing was saved.',
    'not_found' => 'That does not exist, or it is not yours to open.',

    // Said wherever a room is made, on every answer about one, and before a link is handed out.
    'limits' => 'Every copy that leaves carries who it went to, why and when. That makes a copy traceable; it does not stop one. Whoever can read a page can photograph the screen, and their browser may keep what it showed, whether or not there is a button to save it. Share only what you would accept them keeping.',

    'limits_for_guest' => 'Every page carries the name this link was made out to, the purpose and the time you opened it. That makes a copy traceable; it does not stop one from being made. Keep what you were given to the purpose above.',

    'state' => [
        'preparing' => 'Being put together',
        'not_begun' => 'Agreed to, not open yet',
        'open' => 'Open',
        'over' => 'Over',
        'ended' => 'Ended early',
    ],

    'link_state' => [
        'standing' => 'Opens the room',
        'expired' => 'Has ended',
        'revoked' => 'Taken back',
    ],

    'allows' => [
        'view' => 'Read',
        'print' => 'Read and print',
        'download' => 'Read, print and take a copy',
    ],

    'allows_means' => [
        'view' => 'Opens on the page, with no button to print it or to save it.',
        'print' => 'Opens on the page, with a button to print it.',
        'download' => 'Can also be saved as a file, as many times as you say here. The server counts.',
    ],

    'note' => [
        'link_is_passed_on_by_you' => 'This platform sends no mail. Pass the link on yourself, to the person it is for. It is shown once and cannot be shown again.',
        'release_waits' => 'What is in the room goes out once somebody who may approve it has agreed.',
        'a_newer_version' => 'There is a newer version of this paper. The room keeps the one that was put in it.',
        'every_opening_is_recorded' => 'Each time you open or save a document here, that is recorded for the people who shared it.',
        'proof' => 'A room keeps the digest of each paper as it was put in, and of each copy as it left. Two files with the same digest are the same file, to the last character.',
    ],

    // On each page of every copy. It is read back as text, so each value stands as it was typed.
    'stamp' => 'Copy given to :holder, :recipient. For: :purpose. :time',

    // What a guest is told. One sentence for a link that opens nothing, whatever the reason.
    'guest' => [
        'opens_nothing' => 'This link does not open anything now. It may not have begun, have ended or have been taken back. Ask whoever gave it to you.',
        'not_in_this_room' => 'That document is not one of those shared with you here.',
        'not_to_be_taken_away' => 'This document can be read here. It was not shared to be saved as a file.',
        'allowance_used' => 'Every copy agreed for this document has been taken (:count). Ask whoever shared it if you need another.',
        'not_available' => 'This document cannot be opened now. Ask whoever shared it with you.',
    ],

    'proof' => [
        'kept' => 'The file on record here is the one that was put in the room.',
        'not_kept' => 'The file on record here is not the one that was put in the room, so the room no longer serves it.',
        'gone' => 'The file is no longer kept here. Its digest stays.',
        'is_the_original' => 'This digest is that of a paper in this room, as it is on record here and with no stamp on it. It did not leave through the room.',
        'left_by' => 'This is a copy that left through this room.',
        'unknown' => 'No paper in this room and no copy that left it has this digest. A file that was opened and saved again has another one.',
    ],

    'refused_because' => [
        'link_unknown' => 'The link is nobody\'s',
        'link_expired' => 'The link had ended',
        'link_revoked' => 'The link had been taken back',
        'room_preparing' => 'Nothing had been agreed to yet',
        'room_not_begun' => 'The room had not opened yet',
        'room_over' => 'The room was over',
        'room_ended' => 'The room had been ended',
        'turned_off' => 'Data rooms are turned off for this entity',
        'not_in_this_room' => 'The document asked for is not in this room',
        'not_to_be_taken_away' => 'It may be read here and not saved',
        'allowance_used' => 'No copies are left',
        'paper_privileged' => 'The document has been marked privileged since',
        'paper_retired' => 'The document has been taken out of use since',
        'paper_has_no_file' => 'The file is no longer kept',
        'paper_set_aside' => 'The file was set aside by the virus check',
        'paper_awaits_a_scan' => 'The file is waiting for the virus check',
        'paper_is_anothers' => 'The file belongs to a company that is no longer this entity\'s',
        'paper_takes_no_stamp' => 'The file cannot carry a stamp',
        'paper_is_not_the_one_kept' => 'The file on record is not the one put in the room',
        'paper_locked' => 'The file opens with a password',
        'paper_damaged' => 'The file is damaged',
        'paper_too_large' => 'A picture or a page of the file is too large to be drawn with the stamp',
        'paper_hides_a_layer' => 'Part of the file is switched off and could be switched on by whoever has it',
        'no_printer' => 'This server could not put the stamp on it',
    ],

    'redacted' => [
        'title' => ':title, redacted copy',
        'heading' => 'Redacted copy',
        'said' => 'Made from version :version of a document on record. Words were removed in :count places, each shown as :mark. The layout, pictures and signatures of the original are not in this copy.',
        'recognised' => 'The words of the original were recognised from a picture, so some may be wrong or missing. :mark stands where a figure could not be read.',
        'kinds' => [
            'person' => 'A person',
            'identity' => 'An identity or account number',
            'amount' => 'An amount',
            'commercial' => 'Something commercial',
            'advice' => 'Legal advice',
            'other' => 'Something else',
        ],
        'means' => 'A redacted copy is a new document made from the words of the original without the passages you name. The words are not covered over; they are not in the file. A passage is removed everywhere it stands: inside a longer word, parted at the end of a line, and with other spaces or signs between its letters and digits too. Read the copy before you share it: only what you named is gone.',
        'look_twice' => 'The same name may be spelled in more than one way here, and only the letters you choose are removed. Read the copy to its end before you share it, and compare its figures with the original.',
    ],

    'problems' => [
        'name_missing' => 'Give the room a name.',
        'recipient_missing' => 'Say who the room is for.',
        'purpose_too_short' => 'Say what the papers are shared for, in at least 10 characters.',
        'needs_both_days' => 'A room needs its first and its last day.',
        'ends_before_it_begins' => 'The last day is before the first.',
        'end_has_passed' => 'The last day has already passed.',
        'end_too_far_away' => 'The last day is further away than a room may stand open. Choose an earlier one, and let it be agreed to again when it is needed for longer.',
        'already_released' => 'Somebody has agreed to this room as it stands. A later last day is agreed to again; for anything else, make another room.',
        'room_is_over' => 'This room is over. Make another one.',
        'room_is_empty' => 'Put at least one paper in the room first.',
        'already_ended' => 'This room is over already.',
        'reason_missing' => 'Say why it ends.',
        'nothing_to_release' => 'Everything in this room has been agreed to already, until the same day.',

        'paper_unknown' => 'Choose a paper of this entity whose file you may open yourself.',
        'already_in_the_room' => 'This paper is in the room already. To change what may be done with it, take it out and put it in again.',
        'paper_already_out' => 'This paper was taken out already.',
        'use_unknown' => 'Say what the recipient may do with the paper.',
        'needs_a_limit' => 'Say how many copies may be taken, from 1 to 100.',
        'paper_privileged' => 'This paper is marked privileged. It leaves only after somebody has lifted the marker and said why.',
        'paper_retired' => 'This paper has been taken out of use.',
        'paper_is_a_draft' => 'This is the draft of a contract nobody has signed. A person takes a draft outside, once its words are approved.',
        'paper_has_no_file' => 'There is no file with this paper, so there is nothing to share.',
        'paper_set_aside' => 'The file of this paper was set aside by the virus check.',
        'paper_awaits_a_scan' => 'The file of this paper is waiting for the virus check. It can be shared once that is done.',
        'paper_is_anothers' => 'The file of this paper belongs to a company that is not this entity\'s.',
        'paper_is_not_yours' => 'You may not open the file of this paper yourself, so you can neither ask for it to go out nor agree to it. Somebody who may open it can.',
        'paper_takes_no_stamp' => 'Only a PDF, a picture or a plain text can carry the stamp. Save this file as a PDF, record that and share it.',
        'paper_is_not_the_one_kept' => 'The file on record is not the one that arrived, so it is not shared.',
        'paper_locked' => 'This PDF opens with a password or forbids changes, so the stamp cannot be put on it. Record a copy without that.',
        'paper_damaged' => 'This file is damaged, so the stamp cannot be put on it. Save it again and record that.',
        'paper_too_large' => 'A picture or a page of this file is too large for the stamp to be put on it. Record a smaller copy and share that.',
        'paper_hides_a_layer' => 'This PDF has a layer that is switched off, and whoever is sent it could switch it on. Print it to a new PDF as it should be seen, record that and share it.',

        'not_released_yet' => 'Nobody has agreed to this room yet, so a link to it would open nothing.',
        'holder_missing' => 'Say who the link is for.',
        'link_has_ended' => 'The last day of the link has already passed.',
        'link_outlasts_the_room' => 'A link cannot last longer than the room.',
        'link_already_revoked' => 'This link was taken back already.',
        'papers_are_not_yours' => 'There is a paper in this room whose file you may not open yourself, so you cannot make a link to it. Somebody who may open it can.',
        'a_link_opens_too_much' => 'Whoever made one of the links to this room may not open every paper that would go out now. Take that link back first, and let somebody who may open the papers make another.',
        'link_opens_too_much' => 'Whoever made this link may not open every paper that waits to go out. Nothing more goes out until the link is taken back.',

        'state_moved' => 'The room has changed since this was asked. Ask again for what is in it now.',
        'unknown' => 'That room does not exist here.',

        // Making a redacted copy.
        'no_words' => 'No words could be read in this file, so nothing can be removed from them. A scan needs its text recognised first.',
        'words_cut_short' => 'Only part of this file\'s words could be read, so a copy would leave the rest out without saying so.',
        'nothing_named' => 'Name at least one passage to remove.',
        'passage_too_short' => 'A passage to remove needs at least 2 characters.',
        'passage_not_found' => 'One of the passages does not stand in the text as it was read. Copy it from there.',
        'passage_in_the_title' => 'The title of the copy, or the reason, still says one of the passages to be removed.',
        'nothing_left' => 'Nothing would be left of the text.',
        'still_there' => 'A passage could still be read in the finished copy, so it was not kept. Look for the place where the text has it another way, and name that too.',
        'cannot_be_checked' => 'The malware scan has not cleared the finished copy, so it could not be checked and was not kept. Try again in a few minutes.',
        'why_missing' => 'Say why the passages are removed.',
        'words_withheld' => 'The document can name people you may not see, so its words are not shown to you.',
    ],
];

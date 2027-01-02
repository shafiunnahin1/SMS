<?php

// Success messages of the API (docs/I18N.md section 6)
return [
    'saved'              => 'Settings saved.',
    'name_required'      => "The institution's name cannot be empty.",
    'theme_updated'      => 'Theme updated.',
    'logo_uploaded'      => 'Logo uploaded.',
    'terminology_saved'  => 'Terminology updated.',
    'logged_out'         => 'Logged out.',
    'session_ended'      => 'Session ended.',
    'logged_out_all'     => 'Logged out everywhere.',
    'user_logged_out'    => 'User logged out everywhere.',
    'account_unlocked'   => 'Account unlocked.',
    'marked_read'        => 'Marked as read.',
    'reset_sent'         => 'If the account exists, reset instructions have been sent.',
    'password_reset'     => 'Password changed. Please log in again.',
    'password_changed'   => 'Password changed.',
    'admitted'           => 'Admission done.',
    'public_admission_thanks' => 'Thank you! We have your application and will contact you soon.',
    'public_admission_again' => 'Applied again',
    'public_admission_title' => 'New admission application',
    'public_admission_body' => ':name applied for admission on the website.',
    'public_admission_sms' => 'New admission application: :name, :phone',
    'hero_uploaded' => 'Image uploaded.',
    'icon_too_small' => 'This picture is too small; it must be at least :min×:min pixels.',   // D364 LOGO.2
    'map_place_link' => "Not a web link here: write the institution's name on Google Maps, or its coordinates. A link goes in the “Map link” field.",   // D371 WEBD.9
    'album_full' => 'An album can hold up to :max photos.',   // D364 GAL.1
    'photo_too_many_pixels' => 'This picture has too many pixels. Please use a smaller one.',
    'fee_collected'      => 'Payment collected.',
    'locale_saved'       => 'Language saved.',
    'deleted'            => 'Deleted.',
    'activation_resent' => 'If the request is eligible, a new verification message will be sent.',
    'institution_activated_directly' => 'The institution and its first admin are active. Pass on the temporary password safely now; it will not be shown again.',   // D170
    'student_reset_code' => 'Code for a new password of student :id: :code (:minutes minutes). Share it only with your child.',   // D381 STPW.2
    'contact_otp' => 'Code to confirm your new phone / email: :code (:minutes minutes). Do not share it.',   // D292 PRF.1
    'contact_otp_subject' => 'Code to confirm your new email',
    'contact_changed_notice' => 'The :what of your account was changed. If this was not you, tell the institution admin.',
    'contact_changed_subject' => 'Your account details changed',
    'contact_phone' => 'phone number',
    'contact_email' => 'email',
    'roll_taken' => 'Roll :roll already belongs to :name',
    'group_required' => 'Pick a group for this class',
    'group_not_allowed' => 'This class has no groups',
    'section_name_taken' => 'This class and group already has a section with this name',
    'section_unnamed_taken' => 'This class and group already has a list without a section name in this academic year. Give the new section a name',   // D401
    'optional_subject_invalid' => 'Pick a 4th subject of this class and group',
];

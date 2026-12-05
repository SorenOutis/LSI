<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Lesson completion XP
    |--------------------------------------------------------------------------
    |
    | XP is awarded once per (user, lesson) when the lesson first becomes
    | completed — by passing its quiz or by marking a quiz-less lesson
    | complete. The award mirrors to every enrolled section and the active
    | season (same path as Study XP), and is recorded as a single
    | 'Course Lesson' history row. Study-deck items inside a lesson pay
    | through the Study service instead, so learning is never paid twice.
    |
    */

    'lesson_xp' => 10,

];

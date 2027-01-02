<?php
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * German language strings for block_coursectrldates.
 *
 * @package    block_coursectrldates
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['action_error_generic'] = 'Die Änderung konnte nicht gespeichert werden. Es wurde nichts geändert; bitte erneut versuchen.';
$string['action_error_network'] = 'Keine Verbindung zum Server. Es wurde nichts geändert; bitte Verbindung prüfen und erneut versuchen.';
$string['action_error_permission'] = 'Sie dürfen diese Änderung nicht vornehmen, oder Ihre Sitzung ist abgelaufen. Bitte Seite neu laden und erneut versuchen.';
$string['action_error_timeout'] = 'Der Server hat nicht rechtzeitig geantwortet. Die Änderung wurde möglicherweise nicht gespeichert; bitte erneut versuchen.';
$string['block_unavailable'] = 'Die Kurstermine können gerade nicht angezeigt werden. Der Kurs selbst ist davon nicht betroffen; bitte die Seite später neu laden.';
$string['calendar_day'] = '{$a->date}: {$a->count} Termine';
$string['calendar_day_one'] = '{$a->date}: 1 Termin';
$string['calendar_unavailable'] = 'Der Kalender kann gerade nicht angezeigt werden. Die Termine unten sind vollständig.';
$string['config_calendar_header'] = 'Kalender';
$string['config_calendar_weeks'] = 'Anzahl Wochen';
$string['config_events_header'] = 'Terminliste';
$string['config_help_header'] = 'Termin-Assistent';
$string['config_help_trigger_new'] = 'Kurs neu angelegt oder importiert';
$string['config_help_trigger_reset'] = 'Kurs zurückgesetzt';
$string['config_help_trigger_timedeps'] = 'Aktivitäten mit Zeitabhängigkeiten importiert';
$string['config_help_window_weeks'] = 'Zeitfenster (Wochen)';
$string['config_list_count'] = 'Anzahl Termine';
$string['config_list_mode'] = 'Anzeigemodus';
$string['config_list_weeks'] = 'Zeitfenster (Wochen)';
$string['config_mode_count'] = 'Feste Anzahl Termine';
$string['config_mode_timewindow'] = 'Zeitfenster';
$string['config_reset_help'] = 'Termin-Assistent jetzt anzeigen';
$string['config_show_calendar'] = 'Kalender anzeigen';
$string['config_show_help'] = 'Termin-Assistent anbieten';
$string['coursectrldates:addinstance'] = 'Block „Kurstermine“ hinzufügen';
$string['coursectrldates:myaddinstance'] = 'Block „Kurstermine“ im Dashboard hinzufügen';
$string['coursectrldates:view'] = 'Kurs-Terminübersicht anzeigen';
$string['disable_confirm'] = 'Der Termin-Assistent wird in diesem Block für alle Lehrenden des Kurses abgeschaltet. In den Einstellungen des Blocks lässt er sich mit „Termin-Assistent anbieten“ jederzeit wieder einschalten.';
$string['disable_confirm_title'] = 'Termin-Assistent für diesen Kurs deaktivieren?';
$string['entry_unreachable'] = 'Diese Aktivität ist im Kurs nicht mehr vorhanden oder für Sie nicht erreichbar.';
$string['help_later'] = 'Später';
$string['help_later_hint'] = '„Jetzt Termine prüfen“ öffnet die Kursablauf-Zentrale, danach erscheint dieser Hinweis für Sie nicht mehr. „Später“ blendet ihn nur aus, bis Sie die Seite neu laden.';
$string['help_no'] = 'Für diesen Kurs deaktivieren';
$string['help_question'] = 'Sie scheinen neue Inhalte in diesen Kurs importiert zu haben und wir bieten Ihnen die Möglichkeit, deren Termine nun zu verschieben und anzupassen.';
$string['help_question2'] = 'Möchten Sie jetzt in der Kursablauf-Zentrale alle neuen Termine einrichten?';
$string['help_yes'] = 'Jetzt Termine prüfen';
$string['link_settings'] = 'Einstellungen';
$string['link_view'] = 'Aktivität öffnen';
$string['no_events'] = 'In den nächsten {$a} Wochen wurden keine Kurstermine gefunden.';
$string['no_events_count'] = 'Keine bevorstehenden Kurstermine gefunden.';
$string['open_timeline'] = 'Timeline öffnen';
$string['pluginname'] = 'Kurstermine';
$string['privacy:metadata'] = 'Der Block „Kurstermine“ speichert keine eigenen personenbezogenen Daten. Der Anzeigestatus des Termin-Assistenten wird über die zentrale Benutzereinstellungs-API von Moodle verwaltet.';
$string['privacy:metadata:preference:force_show'] = 'Speichert, ob der Termin-Assistent beim nächsten Seitenaufruf für eine bestimmte Block-Instanz einmalig angezeigt werden soll.';
$string['privacy:metadata:preference:splash_dismissed'] = 'Speichert, ob der Termin-Assistent für eine bestimmte Block-Instanz dauerhaft ausgeblendet wurde.';
$string['shift_entry'] = 'Diesen Termin verschieben';
$string['shift_following'] = 'Folgende Termine verschieben';
$string['shift_group'] = 'Termine um {$a} verschieben';
$string['shift_slot'] = 'Diesen Zeitslot verschieben';
$string['splash_title'] = 'Termin-Assistent';
$string['view_all_in_timeline'] = 'Alle in der Timeline anzeigen';

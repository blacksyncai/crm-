<?php

use Illuminate\Support\Facades\DB;
use Webkul\Workspace\Services\IntelligentLists;

it('separates outreach from conversations and re-evaluates queues within the viewer scope', function () {
    if (! extension_loaded('pdo_sqlite')) {
        $this->markTestSkipped('Requires pdo_sqlite');
    }
    $original = DB::getDefaultConnection();
    config(['database.connections.list_fixture' => ['driver' => 'sqlite', 'database' => ':memory:']]);
    DB::setDefaultConnection('list_fixture');
    $this->travelTo(now()->setDate(2026, 12, 27)->setTime(12, 0));
    try {
        $pdo = DB::connection()->getPdo();
        $pdo->sqliteCreateFunction('json_unquote', fn ($value) => $value);
        $pdo->exec(<<<'SQL'
create table organizations(id integer,name text,user_id integer,created_at text);
create table workspace_lead_profiles(organization_id integer,channel text,lifecycle text,lead_score integer,next_follow_up_at text);
create table workspace_communications(organization_id integer,kind text,direction text,status text,data text,created_at text);
create table workspace_organization_activities(organization_id integer,activity_id integer);
create table workspace_mail_links(email_id integer,connection_id integer);
create table workspace_connections(id integer,user_id integer);
create table person_activities(activity_id integer,person_id integer);
create table activities(id integer,type text,additional text,schedule_from text,created_at text,is_done integer,comment text);
create table persons(id integer,organization_id integer);
create table emails(id integer,lead_id integer,person_id integer,folders text,created_at text);
create table leads(id integer,person_id integer,lead_pipeline_id integer,lead_pipeline_stage_id integer);
insert into organizations values (1,'Test',5,'2026-12-27 11:50:00'),(2,'Hidden',7,'2026-12-27 11:30:00');
insert into workspace_lead_profiles values(1,'inbound','prospect',52,'2026-12-27 09:00:00');
insert into persons values(1,1);
insert into leads values(1,1,8,99);
SQL);
        $lists = app(IntelligentLists::class);
        $matches = fn ($key) => $lists->apply($lists->facts([5], 5), ['daily' => $key])->pluck('id')->all();
        expect($matches('speed'))->toBe([1]);
        DB::table('workspace_communications')->insert([
            'organization_id' => 1, 'kind' => 'call', 'direction' => 'outgoing', 'status' => 'completed',
            'data' => json_encode(['outcome' => ['code' => 'voicemail_left']]), 'created_at' => now()->subDays(4),
        ]);
        expect($matches('trying'))->toBe([1])->and($matches('silent'))->toBe([1])->and($matches('fresh'))->toBe([]);
        DB::table('workspace_communications')->insert([
            'organization_id' => 1, 'kind' => 'sms', 'direction' => 'incoming', 'status' => 'received',
            'created_at' => now(),
        ]);
        expect($matches('silent'))->toBe([])->and($matches('trying'))->toBe([]);
        expect($lists->facts([], 5)->count())->toBe(0);
        DB::table('workspace_organization_activities')->insert(['organization_id'=>1,'activity_id'=>1]);
        DB::table('activities')->insert(['id'=>1,'type'=>'meeting','schedule_from'=>now()->addHour(),'is_done'=>0]);
        expect($matches('meetings'))->toBe([1]);
        DB::table('activities')->update(['comment'=>'Cancelled in Google Calendar.']);
        expect($matches('meetings'))->toBe([]);
    } finally {
        $this->travelBack();
        DB::setDefaultConnection($original);
        DB::purge('list_fixture');
    }
});

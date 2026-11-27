<?php

namespace Tests\Feature;

use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\User;
use Tests\TestCase;

class ClassAnnouncementTest extends TestCase
{
    public function test_teachers_can_post_only_to_assigned_classes_and_only_active_students_see_updates(): void
    {
        $teacher = $this->signInAsTeacher();
        $classroom = Classroom::factory()->create(['teacher_id' => $teacher->id]);
        $otherTeacher = User::factory()->teacher()->create();
        $otherClass = Classroom::factory()->create(["teacher_id" => $otherTeacher->id]);
        $student = User::factory()->student()->create();
        $enrollment = Enrollment::create([
            'class_id' => $classroom->id,
            'student_id' => $student->id,
            'status' => 'active',
        ]);

        $post = ['class_id' => $classroom->id, 'title' => 'Quiz moved to Thursday', 'body' => 'Review chapter three.'];
        $this->post(route('teacher.announcements.store'), array_replace($post, ['class_id' => $otherClass->id]))
            ->assertForbidden();
        $this->assertDatabaseCount('class_announcements', 0);

        $this->post(route('teacher.announcements.store'), $post)
            ->assertRedirect(route('teacher.announcements.index'));
        $this->get(route('teacher.announcements.index'))->assertOk()->assertSee($post['title']);

        $this->actingAs($otherTeacher)
            ->get(route('teacher.announcements.index'))->assertOk()->assertDontSee($post['title']);

        $this->actingAs($student)->get(route('student.announcements.index'))
            ->assertOk()->assertSee($post['title'])->assertSee($post['body']);
        $this->post(route('teacher.announcements.store'), $post)->assertForbidden();

        $enrollment->update(['status' => 'completed']);
        $this->get(route('student.announcements.index'))->assertOk()->assertDontSee($post['title']);
        $this->assertDatabaseCount('class_announcements', 1);
    }
}

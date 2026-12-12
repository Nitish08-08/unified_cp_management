from django.urls import path
from core import views

urlpatterns = [
    path('health/', views.health_check),
    path('auth/register/', views.register_student),
    path('auth/mentor-register/', views.register_mentor),
    path('auth/login/', views.login_view),
    path('auth/logout/', views.logout_view),
    path('auth/me/', views.me_view),

    path('dashboard/', views.dashboard_view),
    path('platforms/', views.platforms_view),
    path('platforms/sync/<str:platform_name>/', views.sync_platform_view),
    path('contests/', views.contests_view),
    path('problems/', views.problems_view),
    path('mentor-invites/<int:assignment_id>/respond/', views.respond_mentor_invite),

    path('mentor/dashboard/', views.mentor_dashboard_view),
    path('mentor/invite/', views.mentor_invite_student),
    path('mentor/students/<int:student_id>/', views.mentor_student_detail),

    path('ai/models/', views.ai_coach_models),
    path('ai/conversations/', views.ai_conversations_view),
    path('ai/chat/', views.ai_chat_view),
    path('ai/tasks/<int:task_id>/toggle/', views.toggle_plan_task),
    path('ai/messages/<int:message_id>/feedback/', views.ai_feedback_view),
]

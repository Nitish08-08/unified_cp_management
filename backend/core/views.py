from django.conf import settings
from django.contrib.auth import authenticate
from django.utils import timezone
from rest_framework import permissions, status
from rest_framework.authtoken.models import Token
from rest_framework.decorators import api_view, permission_classes
from rest_framework.response import Response

from core.models import (
    AggregatedStats,
    AIConversation,
    AIFeedback,
    AIMessage,
    AIPlanTask,
    AIPracticePlan,
    Contest,
    ContestPerformance,
    MentorGoal,
    MentorNote,
    MentorStudentAssignment,
    Platform,
    User,
    UserPlatformProfile,
    UserSolvedProblem,
)
from core.serializers import (
    AggregatedStatsSerializer,
    AIConversationSerializer,
    AIMessageSerializer,
    AIPracticePlanSerializer,
    ContestPerformanceSerializer,
    MentorGoalSerializer,
    MentorNoteSerializer,
    MentorStudentAssignmentSerializer,
    PlatformSerializer,
    UserPlatformProfileSerializer,
    UserSerializer,
    UserSolvedProblemSerializer,
)
from core.services.ai_coach import extract_and_save_plan, generate_coach_reply
from core.services.groq_service import AVAILABLE_MODELS
from core.services.scoring import recalculate_aggregated_stats
from core.services.sync_cc import sync_codechef
from core.services.sync_cf import sync_codeforces
from core.services.sync_lc import sync_leetcode


@api_view(['GET'])
@permission_classes([permissions.AllowAny])
def health_check(request):
    return Response({'status': 'ok', 'service': 'Unified CP Management Django API'})


@api_view(['POST'])
@permission_classes([permissions.AllowAny])
def register_student(request):
    name = (request.data.get('name') or '').strip()
    email = (request.data.get('email') or '').strip().lower()
    password = request.data.get('password') or ''
    if not name or not email or len(password) < 6:
        return Response({'error': 'Name, valid email, and password (6+ chars) are required.'}, status=400)
    if User.objects.filter(email=email).exists():
        return Response({'error': 'An account with this email already exists.'}, status=400)

    user = User.objects.create_user(email=email, name=name, password=password, role='student')
    AggregatedStats.objects.create(user=user)
    token, _ = Token.objects.get_or_create(user=user)
    return Response({'token': token.key, 'user': UserSerializer(user).data}, status=201)


@api_view(['POST'])
@permission_classes([permissions.AllowAny])
def register_mentor(request):
    name = (request.data.get('name') or '').strip()
    email = (request.data.get('email') or '').strip().lower()
    password = request.data.get('password') or ''
    secret_key = (request.data.get('secret_key') or '').strip()

    if secret_key != settings.MENTOR_SECRET_KEY:
        return Response({'error': 'Invalid Mentor Secret Passkey.'}, status=403)
    if not name or not email or len(password) < 6:
        return Response({'error': 'Name, valid email, and password (6+ chars) are required.'}, status=400)
    if User.objects.filter(email=email).exists():
        return Response({'error': 'An account with this email already exists.'}, status=400)

    user = User.objects.create_user(email=email, name=name, password=password, role='mentor')
    token, _ = Token.objects.get_or_create(user=user)
    return Response({'token': token.key, 'user': UserSerializer(user).data}, status=201)


@api_view(['POST'])
@permission_classes([permissions.AllowAny])
def login_view(request):
    email = (request.data.get('email') or '').strip().lower()
    password = request.data.get('password') or ''
    user = authenticate(request, username=email, password=password)
    if not user:
        return Response({'error': 'Invalid email or password.'}, status=401)
    token, _ = Token.objects.get_or_create(user=user)
    return Response({'token': token.key, 'user': UserSerializer(user).data})


@api_view(['POST'])
def logout_view(request):
    Token.objects.filter(user=request.user).delete()
    return Response({'ok': True})


@api_view(['GET'])
def me_view(request):
    return Response({'user': UserSerializer(request.user).data})


@api_view(['GET'])
def dashboard_view(request):
    user = request.user
    stats, _ = AggregatedStats.objects.get_or_create(user=user)
    profiles = UserPlatformProfile.objects.filter(user=user).select_related('platform')
    contests = ContestPerformance.objects.filter(profile__user=user).select_related('contest__platform').order_by('-contest__start_time')[:10]
    recent_problems = UserSolvedProblem.objects.filter(user=user).select_related('platform').order_by('-solved_at')[:10]
    invitations = MentorStudentAssignment.objects.filter(student=user, status='pending').select_related('mentor')
    mentors = MentorStudentAssignment.objects.filter(student=user, status='accepted').select_related('mentor')
    goals = MentorGoal.objects.filter(student=user).order_by('-created_at')[:10]

    return Response({
        'user': UserSerializer(user).data,
        'stats': AggregatedStatsSerializer(stats).data,
        'profiles': UserPlatformProfileSerializer(profiles, many=True).data,
        'recent_contests': ContestPerformanceSerializer(contests, many=True).data,
        'recent_problems': UserSolvedProblemSerializer(recent_problems, many=True).data,
        'mentor_invitations': MentorStudentAssignmentSerializer(invitations, many=True).data,
        'assigned_mentors': MentorStudentAssignmentSerializer(mentors, many=True).data,
        'goals': MentorGoalSerializer(goals, many=True).data,
    })


@api_view(['GET', 'POST'])
def platforms_view(request):
    if request.method == 'GET':
        platforms = Platform.objects.all()
        profiles = UserPlatformProfile.objects.filter(user=request.user).select_related('platform')
        return Response({
            'platforms': PlatformSerializer(platforms, many=True).data,
            'profiles': UserPlatformProfileSerializer(profiles, many=True).data,
        })

    platform_name = (request.data.get('platform_name') or '').strip()
    handle = (request.data.get('handle') or '').strip()
    if not platform_name or not handle:
        return Response({'error': 'platform_name and handle are required.'}, status=400)

    try:
        if platform_name.lower() == 'codeforces':
            profile = sync_codeforces(request.user, handle)
        elif platform_name.lower() == 'leetcode':
            profile = sync_leetcode(request.user, handle)
        elif platform_name.lower() == 'codechef':
            profile = sync_codechef(request.user, handle)
        else:
            return Response({'error': f'Unsupported platform: {platform_name}'}, status=400)
        return Response({'profile': UserPlatformProfileSerializer(profile).data})
    except Exception as exc:
        return Response({'error': str(exc)}, status=400)


@api_view(['POST'])
def sync_platform_view(request, platform_name):
    profile = UserPlatformProfile.objects.filter(
        user=request.user, platform__platform_name__iexact=platform_name
    ).first()
    if not profile:
        return Response({'error': f'No {platform_name} handle linked yet.'}, status=404)

    try:
        p_lower = platform_name.lower()
        if p_lower == 'codeforces':
            updated = sync_codeforces(request.user, profile.handle)
        elif p_lower == 'leetcode':
            updated = sync_leetcode(request.user, profile.handle)
        elif p_lower == 'codechef':
            updated = sync_codechef(request.user, profile.handle)
        else:
            return Response({'error': 'Unsupported platform.'}, status=400)
        return Response({'profile': UserPlatformProfileSerializer(updated).data})
    except Exception as exc:
        return Response({'error': str(exc)}, status=400)


@api_view(['GET', 'POST'])
def contests_view(request):
    if request.method == 'GET':
        qs = ContestPerformance.objects.filter(profile__user=request.user).select_related('contest__platform').order_by('-contest__start_time')
        return Response({'contests': ContestPerformanceSerializer(qs, many=True).data})

    platform_id = request.data.get('platform_id')
    contest_name = (request.data.get('contest_name') or '').strip()
    contest_rank = request.data.get('contest_rank')
    rating_change = request.data.get('rating_change')
    new_rating = request.data.get('new_rating')

    if not platform_id or not contest_name:
        return Response({'error': 'platform_id and contest_name are required.'}, status=400)

    platform = Platform.objects.filter(id=platform_id).first()
    if not platform:
        return Response({'error': 'Platform not found.'}, status=404)

    profile, _ = UserPlatformProfile.objects.get_or_create(
        user=request.user, platform=platform, defaults={'handle': request.user.name}
    )
    contest, _ = Contest.objects.get_or_create(
        platform=platform, name=contest_name, defaults={'start_time': timezone.now()}
    )
    perf, _ = ContestPerformance.objects.update_or_create(
        profile=profile,
        contest=contest,
        defaults={
            'contest_rank': int(contest_rank) if contest_rank not in (None, '') else None,
            'rating_change': int(rating_change) if rating_change not in (None, '') else None,
            'new_rating': int(new_rating) if new_rating not in (None, '') else None,
        },
    )
    recalculate_aggregated_stats(request.user)
    return Response({'contest': ContestPerformanceSerializer(perf).data}, status=201)


@api_view(['GET', 'POST'])
def problems_view(request):
    if request.method == 'GET':
        qs = UserSolvedProblem.objects.filter(user=request.user).select_related('platform').order_by('-solved_at')
        return Response({'problems': UserSolvedProblemSerializer(qs, many=True).data})

    platform_id = request.data.get('platform_id')
    problem_code = (request.data.get('problem_code') or '').strip()
    title = (request.data.get('title') or problem_code).strip()
    difficulty = (request.data.get('difficulty_level') or 'Medium').strip()
    topic = (request.data.get('topic') or 'General').strip()

    if not platform_id or not problem_code:
        return Response({'error': 'platform_id and problem_code are required.'}, status=400)

    platform = Platform.objects.filter(id=platform_id).first()
    if not platform:
        return Response({'error': 'Platform not found.'}, status=404)

    prob, _ = UserSolvedProblem.objects.update_or_create(
        user=request.user,
        platform=platform,
        problem_code=problem_code,
        defaults={'title': title, 'difficulty_level': difficulty, 'topic': topic, 'solved_at': timezone.now()},
    )
    recalculate_aggregated_stats(request.user)
    return Response({'problem': UserSolvedProblemSerializer(prob).data}, status=201)


@api_view(['POST'])
def respond_mentor_invite(request, assignment_id):
    assignment = MentorStudentAssignment.objects.filter(id=assignment_id, student=request.user).first()
    if not assignment:
        return Response({'error': 'Invitation not found.'}, status=404)
    action = request.data.get('action')
    if action not in ('accepted', 'rejected'):
        return Response({'error': 'Invalid action.'}, status=400)
    assignment.status = action
    assignment.responded_at = timezone.now()
    assignment.save()
    return Response({'assignment': MentorStudentAssignmentSerializer(assignment).data})


# ---------------- MENTOR ENDPOINTS ----------------

@api_view(['GET'])
def mentor_dashboard_view(request):
    if request.user.role != 'mentor':
        return Response({'error': 'Mentor access required.'}, status=403)

    accepted = MentorStudentAssignment.objects.filter(mentor=request.user, status='accepted').select_related('student')
    pending = MentorStudentAssignment.objects.filter(mentor=request.user, status='pending').select_related('student')

    students_data = []
    for a in accepted:
        s = a.student
        stats = AggregatedStats.objects.filter(user=s).first()
        profiles = UserPlatformProfile.objects.filter(user=s).select_related('platform')
        students_data.append({
            'student': UserSerializer(s).data,
            'stats': AggregatedStatsSerializer(stats).data if stats else None,
            'profiles': UserPlatformProfileSerializer(profiles, many=True).data,
        })

    return Response({
        'students': students_data,
        'pending_invitations': MentorStudentAssignmentSerializer(pending, many=True).data,
    })


@api_view(['POST'])
def mentor_invite_student(request):
    if request.user.role != 'mentor':
        return Response({'error': 'Mentor access required.'}, status=403)
    email = (request.data.get('student_email') or '').strip().lower()
    student = User.objects.filter(email=email, role='student').first()
    if not student:
        return Response({'error': 'No student found with that email.'}, status=404)
    assignment, created = MentorStudentAssignment.objects.get_or_create(
        mentor=request.user, student=student, defaults={'status': 'pending'}
    )
    if not created and assignment.status == 'rejected':
        assignment.status = 'pending'
        assignment.save()
    return Response({'assignment': MentorStudentAssignmentSerializer(assignment).data}, status=201)


@api_view(['GET', 'POST'])
def mentor_student_detail(request, student_id):
    if request.user.role != 'mentor':
        return Response({'error': 'Mentor access required.'}, status=403)

    # Strict IDOR protection
    has_access = MentorStudentAssignment.objects.filter(
        mentor=request.user, student_id=student_id, status='accepted'
    ).exists()
    if not has_access:
        return Response({'error': 'Forbidden: You are not assigned to this student.'}, status=403)

    student = User.objects.get(id=student_id)

    if request.method == 'POST':
        note_text = (request.data.get('note_text') or '').strip()
        goal_title = (request.data.get('goal_title') or '').strip()
        if note_text:
            note = MentorNote.objects.create(mentor=request.user, student=student, note_text=note_text)
            return Response({'note': MentorNoteSerializer(note).data}, status=201)
        if goal_title:
            goal = MentorGoal.objects.create(
                mentor=request.user,
                student=student,
                goal_title=goal_title,
                target_problems=request.data.get('target_problems') or None,
                target_rating=request.data.get('target_rating') or None,
            )
            return Response({'goal': MentorGoalSerializer(goal).data}, status=201)
        return Response({'error': 'Provide note_text or goal_title.'}, status=400)

    stats = AggregatedStats.objects.filter(user=student).first()
    profiles = UserPlatformProfile.objects.filter(user=student).select_related('platform')
    notes = MentorNote.objects.filter(mentor=request.user, student=student).order_by('-created_at')
    goals = MentorGoal.objects.filter(mentor=request.user, student=student).order_by('-created_at')
    problems = UserSolvedProblem.objects.filter(user=student).select_related('platform').order_by('-solved_at')[:15]

    return Response({
        'student': UserSerializer(student).data,
        'stats': AggregatedStatsSerializer(stats).data if stats else None,
        'profiles': UserPlatformProfileSerializer(profiles, many=True).data,
        'notes': MentorNoteSerializer(notes, many=True).data,
        'goals': MentorGoalSerializer(goals, many=True).data,
        'recent_problems': UserSolvedProblemSerializer(problems, many=True).data,
    })


# ---------------- AI COACH ENDPOINTS ----------------

@api_view(['GET'])
def ai_coach_models(request):
    return Response({
        'models': AVAILABLE_MODELS,
        'default_model': settings.GROQ_MODEL,
        'has_server_key': bool(settings.GROQ_API_KEY),
    })


@api_view(['GET', 'POST'])
def ai_conversations_view(request):
    if request.method == 'GET':
        convs = AIConversation.objects.filter(user=request.user).order_by('-updated_at')[:20]
        plans = AIPracticePlan.objects.filter(user=request.user).prefetch_related('tasks').order_by('-created_at')[:5]
        return Response({
            'conversations': AIConversationSerializer(convs, many=True).data,
            'practice_plans': AIPracticePlanSerializer(plans, many=True).data,
        })

    title = (request.data.get('title') or 'New Conversation').strip()
    conv = AIConversation.objects.create(user=request.user, title=title)
    return Response({'conversation': AIConversationSerializer(conv).data}, status=201)


@api_view(['POST'])
def ai_chat_view(request):
    prompt = (request.data.get('message') or '').strip()
    if not prompt:
        return Response({'error': 'Message cannot be empty.'}, status=400)

    conv_id = request.data.get('conversation_id')
    if conv_id:
        conv = AIConversation.objects.filter(id=conv_id, user=request.user).first()
        if not conv:
            return Response({'error': 'Conversation not found.'}, status=404)
    else:
        conv = AIConversation.objects.create(user=request.user, title=prompt[:60])

    history = list(conv.messages.order_by('created_at'))
    user_msg = AIMessage.objects.create(conversation=conv, role='user', content=prompt)

    model = request.data.get('model')
    api_key = request.data.get('api_key')
    result = generate_coach_reply(request.user, conv, prompt, history, model=model, api_key=api_key)

    if not result['ok']:
        return Response({'error': result['error'], 'conversation_id': conv.id}, status=502)

    assistant_msg = AIMessage.objects.create(
        conversation=conv,
        role='assistant',
        content=result['content'],
        metadata={'model': result['model'], 'usage': result.get('usage', {})},
    )
    conv.save()  # bump updated_at
    plan = extract_and_save_plan(request.user, conv, result['content'])

    return Response({
        'conversation_id': conv.id,
        'user_message': AIMessageSerializer(user_msg).data,
        'assistant_message': AIMessageSerializer(assistant_msg).data,
        'plan_created': AIPracticePlanSerializer(plan).data if plan else None,
    })


@api_view(['POST'])
def toggle_plan_task(request, task_id):
    task = AIPlanTask.objects.filter(id=task_id, plan__user=request.user).first()
    if not task:
        return Response({'error': 'Task not found.'}, status=404)
    task.is_completed = not task.is_completed
    task.completed_at = timezone.now() if task.is_completed else None
    task.save()
    return Response({'id': task.id, 'is_completed': task.is_completed})


@api_view(['POST'])
def ai_feedback_view(request, message_id):
    msg = AIMessage.objects.filter(id=message_id, conversation__user=request.user).first()
    if not msg:
        return Response({'error': 'Message not found.'}, status=404)
    rating = request.data.get('rating')
    if rating not in ('up', 'down'):
        return Response({'error': 'Rating must be up or down.'}, status=400)
    AIFeedback.objects.create(message=msg, user=request.user, rating=rating)
    return Response({'ok': True})

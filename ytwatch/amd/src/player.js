/* global YT */
define(['jquery'], function($) {
    return {
        init: function() {
            var cmid = $('input[name="cmid"]').length ? $('input[name="cmid"]').val() : null;
            if (!cmid) {
                var urlParams = new URLSearchParams(window.location.search);
                cmid = urlParams.get('id');
            }

            var ytContainer = $('#ytplayer');
            var localPlayer = document.getElementById('localplayer');

            var player = null;
            var lastReportedPosition = -1;
            var currentAttemptId = 0;
            var videoDuration = 0;
            var isPlaying = false;
            var isLockedOut = false;
            var mp4Initialized = false;
            var videoEnded = 0;
            var isNewAttemptPending = false;
            var lastUIUpdateTime = Date.now();

            var containerElem = $('#ytwatch-media-container');
            var startAt = parseInt(containerElem.data('startat'), 10) || 0;
            var localWatched = parseFloat(containerElem.data('totalwatched')) || 0;
            var maxAttempts = parseInt(containerElem.data('maxattempts'), 10) || 0;
            var currentAttemptNum = parseInt(containerElem.data('currentattempt'), 10) || 1;

            var uiContainer = $('.ytwatch-progress-container');
            var requiredTime = uiContainer.length ? parseInt(uiContainer.data('requiredtime'), 10) : 0;

            $('#ytwatch-fullscreen-btn').on('click', function() {
                var elem = document.getElementById('ytwatch-media-container');
                if (!document.fullscreenElement) {
                    if (elem.requestFullscreen) {
                        elem.requestFullscreen();
                    } else if (elem.webkitRequestFullscreen) {
                        elem.webkitRequestFullscreen();
                    } else if (elem.msRequestFullscreen) {
                        elem.msRequestFullscreen();
                    }
                } else {
                    if (document.exitFullscreen) {
                        document.exitFullscreen();
                    }
                }
            });

            var triggerLockout = function() {
                isLockedOut = true;
                if (player && typeof player.pauseVideo === 'function') {
                    player.pauseVideo();
                }
                if (localPlayer) {
                    localPlayer.pause();
                }
                var lockMsg = '<div style="color:white; padding:40px; text-align:center;">' +
                              '<h2>Locked Out</h2><p>Maximum attempts reached.</p></div>';
                containerElem.html(lockMsg);
                $('#ytwatch-attempt-text').text('Locked Out');
            };

            var sendPing = function(isBeacon) {
                if (isLockedOut) {
                    return;
                }

                var currentPos = 0;
                if (localPlayer) {
                    currentPos = localPlayer.currentTime;
                } else if (player && typeof player.getCurrentTime === 'function') {
                    currentPos = player.getCurrentTime();
                }

                var timespent = 0;
                if (isPlaying && lastReportedPosition >= 0) {
                    timespent = currentPos - lastReportedPosition;
                }

                if (timespent < 0) {
                    timespent = 0;
                }

                timespent = Math.round(timespent);
                lastReportedPosition = currentPos;

                if (isBeacon && timespent > 0 && timespent <= 15) {
                    var data = new FormData();
                    data.append('cmid', cmid);
                    data.append('position', currentPos);
                    data.append('timespent', timespent);
                    data.append('attemptid', currentAttemptId);
                    data.append('duration', videoDuration);
                    data.append('ended', videoEnded);
                    data.append('sesskey', M.cfg.sesskey);
                    navigator.sendBeacon(M.cfg.wwwroot + '/mod/ytwatch/ajax.php', data);
                    return;
                }

                if (timespent <= 0 && isPlaying && videoEnded === 0) {
                    return;
                }

                $.ajax({
                    method: 'POST',
                    url: M.cfg.wwwroot + '/mod/ytwatch/ajax.php',
                    dataType: 'json',
                    data: {
                        cmid: cmid,
                        position: currentPos,
                        timespent: timespent,
                        attemptid: currentAttemptId,
                        duration: videoDuration,
                        ended: videoEnded,
                        sesskey: M.cfg.sesskey
                    }
                }).done(function(response) {
                    if (response && response.iscompleted === 1) {
                        isLockedOut = true;
                        if (player && typeof player.pauseVideo === 'function') {
                            player.pauseVideo();
                        }
                        if (localPlayer) {
                            localPlayer.pause();
                        }
                        var doneSvg = '<svg width="40" height="40" viewBox="0 0 24 24" fill="white">' +
                                      '<path d="M9 16.2L4.8 12l-1.4 1.4L9 19 21 7l-1.4-1.4L9 16.2z"/></svg>';
                        var doneMsg = '<div style="color:white; padding:40px; text-align:center; ' +
                                      'position:absolute; top:50%; left:50%; transform:translate(-50%, -50%); ' +
                                      'width:100%;">' +
                                      '<div style="width: 80px; height: 80px; background: #28a745; ' +
                                      'border-radius: 50%; display: flex; align-items: center; ' +
                                      'justify-content: center; margin: 0 auto 15px;">' + doneSvg + '</div>' +
                                      '<h2>Activity Completed</h2><p>You have successfully finished this video.</p></div>';
                        containerElem.html(doneMsg);
                        var badgeHtml = '<span class="badge badge-success text-bg-success" ' +
                                        'style="font-size: 1rem;">Completed</span>';
                        $('#ytwatch-timer-wrapper').html(badgeHtml);
                        return;
                    }
                    if (response && response.status === 'lockedout') {
                        triggerLockout();
                        return;
                    }
                    if (response && response.attemptid) {
                        currentAttemptId = parseInt(response.attemptid, 10);
                    }
                    if (response && response.attempttext) {
                        $('#ytwatch-attempt-text').text(response.attempttext);
                    }
                    if (response && response.totalwatched !== undefined) {
                        localWatched = parseFloat(response.totalwatched);
                    }
                }).fail(function() {});
            };

            var handlePause = function() {
                if (!isPlaying || isLockedOut) {
                    return;
                }
                sendPing(true);
                isPlaying = false;
                currentAttemptId = 0;
                isNewAttemptPending = true;

                if (player && typeof player.pauseVideo === 'function') {
                    player.pauseVideo();
                }
                if (localPlayer) {
                    localPlayer.pause();
                }
            };

            var handlePlay = function() {
                if (isLockedOut) {
                    return;
                }

                if (isNewAttemptPending) {
                    currentAttemptNum++;
                    isNewAttemptPending = false;

                    if (maxAttempts > 0 && currentAttemptNum > maxAttempts) {
                        triggerLockout();
                        return;
                    }

                    if (maxAttempts > 0) {
                        $('#ytwatch-attempt-text').text('Attempt ' + currentAttemptNum + ' of ' + maxAttempts);
                    } else {
                        $('#ytwatch-attempt-text').text('Attempt ' + currentAttemptNum + ' (Unlimited)');
                    }
                }

                if (localPlayer && localPlayer.duration) {
                    videoDuration = Math.round(localPlayer.duration);
                } else if (player && typeof player.getDuration === 'function') {
                    videoDuration = Math.round(player.getDuration());
                }

                containerElem.css('cursor', 'pointer').off('click').on('click', function() {
                    if (localPlayer) {
                        var p = localPlayer.play();
                        if (p !== undefined) {
                            p.catch(function(){});
                        }
                    }
                    if (player && typeof player.playVideo === 'function') {
                        player.playVideo();
                    }
                });

                if (localPlayer) {
                    var playPromise = localPlayer.play();
                    if (playPromise !== undefined) {
                        playPromise.catch(function() {
                            $('#master-play-overlay').fadeIn();
                        });
                    }
                } else if (player && typeof player.playVideo === 'function') {
                    player.playVideo();
                }

                // Sync the visual UI tracker timer
                lastUIUpdateTime = Date.now();
            };

            $('#master-play-overlay').on('click', function() {
                $(this).fadeOut();
                handlePlay();
            });

            document.addEventListener('visibilitychange', function() {
                if (document.hidden) {
                    handlePause();
                } else {
                    handlePlay();
                }
            });

            $(window).on('blur', function() {
                setTimeout(function() {
                    if (document.activeElement instanceof HTMLIFrameElement) {
                        return;
                    }
                    handlePause();
                }, 50);
            });

            $(window).on('focus', function() {
                handlePlay();
            });

            // --- HIGH PRECISION 100ms VISUAL LOOP ---
            setInterval(function() {
                if (!uiContainer.length || $('#ytwatch-timer').length === 0 || isLockedOut) {
                    return;
                }

                if (isPlaying) {
                    var targetTime = requiredTime > 0 ? requiredTime : videoDuration;
                    if (targetTime === 0) {
                        return;
                    }

                    var now = Date.now();
                    var delta = (now - lastUIUpdateTime) / 1000;
                    lastUIUpdateTime = now;

                    localWatched += delta;
                    var left = Math.max(0, targetTime - localWatched);

                    $('#ytwatch-timer').text(Math.ceil(left) + 's');

                    if (left <= 0) {
                        var doneBadge = '<span class="badge badge-success text-bg-success" ' +
                                        'style="font-size: 1rem;">Completed</span>';
                        $('#ytwatch-timer-wrapper').html(doneBadge);
                    }
                }
            }, 100);

            setInterval(function() {
                sendPing(false);
            }, 5000);

            if (localPlayer) {
                localPlayer.addEventListener('loadedmetadata', function() {
                    videoDuration = Math.round(localPlayer.duration);
                    if (!mp4Initialized) {
                        if (startAt > 0) {
                            localPlayer.currentTime = startAt;
                        }
                        mp4Initialized = true;
                    }
                    handlePlay();
                });

                localPlayer.addEventListener('play', function() {
                    isPlaying = true;
                    $('#master-play-overlay').fadeOut();
                    lastReportedPosition = localPlayer.currentTime;
                    lastUIUpdateTime = Date.now();
                    sendPing(false);
                });

                localPlayer.addEventListener('pause', function() {
                    if (isPlaying) {
                        handlePause();
                    }
                });

                localPlayer.addEventListener('ended', function() {
                    videoEnded = 1;
                    sendPing(false);
                });
            }

            if (ytContainer.length) {
                var videoId = ytContainer.data('videoid');
                window.onYouTubeIframeAPIReady = function() {
                    player = new YT.Player('ytplayer', {
                        height: '100%',
                        width: '100%',
                        videoId: videoId,
                        playerVars: {
                            'controls': 0,
                            'disablekb': 1,
                            'rel': 0,
                            'modestbranding': 1,
                            'origin': window.location.origin
                        },
                        events: {
                            'onReady': function() {
                                if (startAt > 0) {
                                    player.seekTo(startAt, true);
                                }
                                handlePlay();
                            },
                            'onStateChange': function(event) {
                                if (event.data === YT.PlayerState.PLAYING) {
                                    videoDuration = Math.round(player.getDuration());
                                    isPlaying = true;
                                    $('#master-play-overlay').fadeOut();
                                    lastReportedPosition = player.getCurrentTime();
                                    lastUIUpdateTime = Date.now();
                                    sendPing(false);
                                } else if (event.data === YT.PlayerState.PAUSED) {
                                    if (isPlaying) {
                                        handlePause();
                                    }
                                } else if (event.data === YT.PlayerState.ENDED) {
                                    videoEnded = 1;
                                    sendPing(false);
                                    if (isPlaying) {
                                        handlePause();
                                    }
                                }
                            }
                        }
                    });
                };
                $.getScript('https://www.youtube.com/iframe_api');
            }
        }
    };
});
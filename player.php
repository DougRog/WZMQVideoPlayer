<?php

  $VideoDBServer = 'localhost:3306';
  $VideoDBUsername = '';
  $VideoDBPassword = '';
  $VideoDBName = '';

  $conn = new mysqli($VideoDBServer, $VideoDBUsername, $VideoDBPassword, $VideoDBName);

  if ($conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
  }

  $sql = "SELECT ClipAssetID, ClipName, ClipThumbnail FROM Clips WHERE ClipPlaybackID='" . esc_html( $attributes['video-id'] ) . "'";
  $result = mysqli_query($conn, $sql);

  if (mysqli_num_rows($result) > 0) {
    while($row = mysqli_fetch_assoc($result)) {
      if($row["ClipThumbnail"] != ""){
        $VideoPoster = "https://video.wzmq19.com/thumbnails/" . $row["ClipThumbnail"];
      }
      else{
        $VideoPoster = "https://image.mux.com/" . esc_html( $attributes['video-id'] ) . "/thumbnail.jpg";
      }
?>

<!-- Include Google IMA SDK -->
<script src="https://imasdk.googleapis.com/js/sdkloader/ima3.js"></script>
<!-- Include Mux Player -->
<script src="https://cdn.jsdelivr.net/npm/@mux/mux-player"></script>

<div class="video-container">
  <mux-player
    id="mux-player-<?php echo $row["ClipAssetID"]; ?>"
    stream-type="on-demand"
    playback-id="<?php echo esc_html( $attributes['video-id'] ); ?>"
    metadata-video-title="<?php echo esc_attr($row["ClipName"]); ?>"
    poster="<?php echo esc_url($VideoPoster); ?>"
    preload="metadata"
    playsinline
  ></mux-player>

  <!-- Ad container overlay - completely removed from layout flow -->
  <div
    id="ad-container-<?php echo $row["ClipAssetID"]; ?>"
    class="ad-container"
  ></div>

  <!-- Play overlay for mobile - captures user gesture for IMA SDK -->
  <div
    id="play-overlay-<?php echo $row["ClipAssetID"]; ?>"
    class="play-overlay"
  >
    <svg class="play-overlay-btn" viewBox="0 0 80 80" xmlns="http://www.w3.org/2000/svg">
      <circle cx="40" cy="40" r="38" fill="rgba(0,0,0,0.6)" stroke="white" stroke-width="2"/>
      <polygon points="32,24 32,56 58,40" fill="white"/>
    </svg>
  </div>
</div>

<script>
(function() {
  var clipAssetID = '<?php echo $row["ClipAssetID"]; ?>';
  var muxPlayer = document.getElementById('mux-player-' + clipAssetID);
  var adContainer = document.getElementById('ad-container-' + clipAssetID);
  var playOverlay = document.getElementById('play-overlay-' + clipAssetID);

  var adDisplayContainer;
  var adsLoader;
  var adsManager;
  var isAdPlaying = false;
  var contentResumeRequested = false;
  var hasPlayedPreroll = false;
  var adLoadTimeoutId;
  var AD_LOAD_TIMEOUT_MS = 8000;

  function isMobile() {
    return /Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent) ||
      (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  }

  // Get the underlying <video> element from mux-player.
  // IMA SDK needs the actual video element (not the web component)
  // so it can reuse it for ad playback on mobile/iOS.
  function getVideoElement() {
    try {
      if (muxPlayer.media && muxPlayer.media.nativeEl) {
        return muxPlayer.media.nativeEl;
      }
      if (muxPlayer.shadowRoot) {
        var video = muxPlayer.shadowRoot.querySelector('video');
        if (video) return video;
      }
    } catch(e) {
      console.warn('Could not get native video element:', e);
    }
    return muxPlayer;
  }

  // Wait for mux-player to be ready
  muxPlayer.addEventListener('loadstart', function initHandler() {
    muxPlayer.removeEventListener('loadstart', initHandler);
    initializeAds();
  });

  function initializeAds() {
    try {
      var videoElement = getVideoElement();
      adDisplayContainer = new google.ima.AdDisplayContainer(adContainer, videoElement);

      adsLoader = new google.ima.AdsLoader(adDisplayContainer);

      adsLoader.addEventListener(
        google.ima.AdsManagerLoadedEvent.Type.ADS_MANAGER_LOADED,
        onAdsManagerLoaded,
        false
      );
      adsLoader.addEventListener(
        google.ima.AdErrorEvent.Type.AD_ERROR,
        onAdError,
        false
      );

      setupPlayInterception();

    } catch (error) {
      console.error('Error initializing ads:', error);
      if (playOverlay) playOverlay.style.display = 'none';
    }
  }

  function setupPlayInterception() {
    if (isMobile()) {
      // Mobile/iOS: show play overlay to capture user gesture.
      // This is required because iOS needs a direct user interaction
      // to initialize the ad display container and unlock video playback.
      playOverlay.style.display = 'flex';

      playOverlay.addEventListener('click', function handleOverlayClick(e) {
        e.stopPropagation();
        playOverlay.removeEventListener('click', handleOverlayClick);
        playOverlay.style.display = 'none';
        handleFirstPlay();
      });
    } else {
      // Desktop: intercept the first play event
      playOverlay.style.display = 'none';
      var hasTriggered = false;

      muxPlayer.addEventListener('play', function(event) {
        if (!hasTriggered && !hasPlayedPreroll) {
          hasTriggered = true;
          muxPlayer.pause();
          handleFirstPlay();
        }
      });
    }
  }

  function handleFirstPlay() {
    try {
      // adDisplayContainer.initialize() MUST be called in a user gesture
      // context on iOS, otherwise ad playback will fail silently.
      adDisplayContainer.initialize();
      requestAds();
    } catch(error) {
      console.error('Error handling first play:', error);
      hasPlayedPreroll = true;
      playContent();
    }
  }

  function requestAds() {
    try {
      var adsRequest = new google.ima.AdsRequest();
      adsRequest.adTagUrl = 'https://googleads.g.doubleclick.net/pagead/ads?ad_type=video&client=ca-video-pub-4968145218643279&videoad_start_delay=0&description_url=http%3A%2F%2Fwww.google.com&max_ad_duration=40000&adtest=on';

      var playerRect = muxPlayer.getBoundingClientRect();
      adsRequest.linearAdSlotWidth = Math.floor(playerRect.width) || 640;
      adsRequest.linearAdSlotHeight = Math.floor(playerRect.height) || 360;
      adsRequest.nonLinearAdSlotWidth = Math.floor(playerRect.width) || 640;
      adsRequest.nonLinearAdSlotHeight = 150;

      adsLoader.requestAds(adsRequest);

      // Timeout: if ads don't load in time, play content directly.
      // Prevents the player from getting stuck on slow mobile connections.
      adLoadTimeoutId = setTimeout(function() {
        console.warn('Ad load timeout reached, playing content');
        onAdError();
      }, AD_LOAD_TIMEOUT_MS);

    } catch (error) {
      console.error('Error requesting ads:', error);
      onAdError();
    }
  }

  function onAdsManagerLoaded(adsManagerLoadedEvent) {
    clearTimeout(adLoadTimeoutId);

    try {
      var adsRenderingSettings = new google.ima.AdsRenderingSettings();
      adsRenderingSettings.restoreCustomPlaybackStateOnAdBreakComplete = true;

      adsManager = adsManagerLoadedEvent.getAdsManager(
        getVideoElement(),
        adsRenderingSettings
      );

      adsManager.addEventListener(google.ima.AdErrorEvent.Type.AD_ERROR, onAdError);
      adsManager.addEventListener(google.ima.AdEvent.Type.CONTENT_PAUSE_REQUESTED, onContentPauseRequested);
      adsManager.addEventListener(google.ima.AdEvent.Type.CONTENT_RESUME_REQUESTED, onContentResumeRequested);
      adsManager.addEventListener(google.ima.AdEvent.Type.ALL_ADS_COMPLETED, onAllAdsCompleted);
      adsManager.addEventListener(google.ima.AdEvent.Type.LOADED, onAdLoaded);
      adsManager.addEventListener(google.ima.AdEvent.Type.STARTED, onAdStarted);
      adsManager.addEventListener(google.ima.AdEvent.Type.COMPLETE, onAdComplete);

      var playerRect = muxPlayer.getBoundingClientRect();
      var width = Math.floor(playerRect.width) || 640;
      var height = Math.floor(playerRect.height) || 360;

      adsManager.init(width, height, google.ima.ViewMode.NORMAL);
      adsManager.start();

    } catch (adError) {
      console.error('Error in ads manager loaded:', adError);
      onAdError();
    }
  }

  function onAdLoaded(adEvent) {
    console.log('Ad loaded');
    if (!adEvent.getAd().isLinear()) {
      onContentResumeRequested();
    }
  }

  function onAdStarted(adEvent) {
    console.log('Ad started');
    isAdPlaying = true;
  }

  function onAdComplete(adEvent) {
    console.log('Ad completed');
    isAdPlaying = false;
  }

  function onAllAdsCompleted(adEvent) {
    console.log('All ads completed');
    hasPlayedPreroll = true;
    if (adsManager) {
      adsManager.destroy();
      adsManager = null;
    }
  }

  function onAdError(adErrorEvent) {
    if (adErrorEvent && adErrorEvent.getError) {
      console.error('Ad error:', adErrorEvent.getError());
    } else {
      console.error('Ad error: Unknown ad error');
    }

    clearTimeout(adLoadTimeoutId);

    adContainer.classList.remove('active');
    isAdPlaying = false;
    hasPlayedPreroll = true;

    if (adsManager) {
      adsManager.destroy();
      adsManager = null;
    }

    playContent();
  }

  function onContentPauseRequested() {
    console.log('Content pause requested');
    isAdPlaying = true;
    muxPlayer.pause();

    adContainer.classList.add('active');
  }

  function onContentResumeRequested() {
    console.log('Content resume requested');
    contentResumeRequested = true;
    isAdPlaying = false;
    hasPlayedPreroll = true;

    adContainer.classList.remove('active');

    playContent();
  }

  function playContent() {
    try {
      var playPromise = muxPlayer.play();
      if (playPromise !== undefined) {
        playPromise.catch(function(error) {
          console.error('Error playing content:', error);
          // On iOS, if play() is rejected (user gesture required),
          // show the play overlay so the user can tap again.
          if (isMobile() && playOverlay) {
            playOverlay.style.display = 'flex';
            playOverlay.addEventListener('click', function retryPlay() {
              playOverlay.removeEventListener('click', retryPlay);
              playOverlay.style.display = 'none';
              muxPlayer.play().catch(function(e) {
                console.error('Retry play failed:', e);
              });
            });
          }
        });
      }
    } catch (error) {
      console.error('Error in playContent:', error);
    }
  }

  // Handle player events during ad playback
  muxPlayer.addEventListener('pause', function() {
    if (adsManager && isAdPlaying) {
      adsManager.pause();
    }
  });

  // Fixed: 'resume' is not a valid media event; use 'playing' instead
  muxPlayer.addEventListener('playing', function() {
    if (adsManager && isAdPlaying) {
      adsManager.resume();
    }
  });

  // Handle window resize
  function handleResize() {
    if (adsManager) {
      var playerRect = muxPlayer.getBoundingClientRect();
      var width = Math.floor(playerRect.width) || 640;
      var height = Math.floor(playerRect.height) || 360;
      adsManager.resize(width, height, google.ima.ViewMode.NORMAL);
    }
  }

  window.addEventListener('resize', handleResize);

  // Handle orientation changes on mobile (delay to get accurate dimensions)
  window.addEventListener('orientationchange', function() {
    setTimeout(handleResize, 300);
  });

  // Clean up on page unload
  window.addEventListener('beforeunload', function() {
    clearTimeout(adLoadTimeoutId);
    if (adsManager) {
      adsManager.destroy();
    }
    if (adDisplayContainer) {
      adDisplayContainer.destroy();
    }
  });

})();
</script>

<style>
.video-container {
  position: relative;
  display: inline-block;
  width: 100%;
  max-width: none;
  margin: 0;
  padding: 0;
  /* Ensure container only takes up space of its content */
  line-height: 0;
}

mux-player {
  display: block;
  width: 100%;
  height: auto;
  margin: 0;
  padding: 0;
  /* Reset any default styling */
  line-height: normal;
}

.ad-container {
  /* Completely remove from layout flow */
  position: absolute;
  top: 0;
  left: 0;
  right: 0;
  bottom: 0;
  width: 100%;
  height: 100%;
  background-color: #000;
  z-index: 1000;

  /* Hidden by default - takes up no space */
  display: none;
  visibility: hidden;
  opacity: 0;

  /* Center ad content */
  align-items: center;
  justify-content: center;

  /* Ensure it doesn't interfere with layout */
  margin: 0;
  padding: 0;
  border: none;
  outline: none;

  /* Ensure touch events work on mobile */
  touch-action: manipulation;
  -webkit-tap-highlight-color: transparent;
}

.ad-container.active {
  display: flex !important;
  visibility: visible !important;
  opacity: 1 !important;
}

.play-overlay {
  position: absolute;
  top: 0;
  left: 0;
  right: 0;
  bottom: 0;
  width: 100%;
  height: 100%;
  z-index: 999;
  display: none;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  background-color: rgba(0, 0, 0, 0.3);
  touch-action: manipulation;
  -webkit-tap-highlight-color: transparent;
}

.play-overlay-btn {
  width: 80px;
  height: 80px;
  opacity: 0.9;
  transition: opacity 0.2s;
}

.play-overlay:hover .play-overlay-btn,
.play-overlay:active .play-overlay-btn {
  opacity: 1;
}

/* Ensure no spacing issues */
.video-container * {
  box-sizing: border-box;
}
</style>

<?php
    }
  }
  else {
    echo "<!-- No video found for playback ID: " . esc_html( $attributes['video-id'] ) . " -->";
  }

  // Close database connection
  $conn->close();
?>

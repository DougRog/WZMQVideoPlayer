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
  ></mux-player>
  
  <!-- Ad container overlay - completely removed from layout flow -->
  <div 
    id="ad-container-<?php echo $row["ClipAssetID"]; ?>" 
    class="ad-container"
  ></div>
</div>

<script>
(function() {
  const clipAssetID = '<?php echo $row["ClipAssetID"]; ?>';
  const muxPlayer = document.getElementById('mux-player-' + clipAssetID);
  const adContainer = document.getElementById('ad-container-' + clipAssetID);
  
  let adDisplayContainer;
  let adsLoader;
  let adsManager;
  let playButton;
  let isAdPlaying = false;
  let contentResumeRequested = false;
  let hasPlayedPreroll = false;

  // Wait for mux-player to be ready
  muxPlayer.addEventListener('loadstart', initializeAds);

  function initializeAds() {
    try {
      // Create ad display container
      adDisplayContainer = new google.ima.AdDisplayContainer(adContainer, muxPlayer);
      
      // Create ads loader
      adsLoader = new google.ima.AdsLoader(adDisplayContainer);
      
      // Listen to ads loader events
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

      // Set up play button listener
      setupPlayListener();
      
    } catch (error) {
      console.error('Error initializing ads:', error);
      // Continue without ads if initialization fails
    }
  }

  function setupPlayListener() {
    let hasTriggeredInitialPlay = false;
    
    muxPlayer.addEventListener('play', function(event) {
      if (!hasTriggeredInitialPlay && !hasPlayedPreroll) {
        hasTriggeredInitialPlay = true;
        event.preventDefault();
        muxPlayer.pause();
        requestAds();
      }
    });
  }

  function requestAds() {
    try {
      // Initialize the container
      adDisplayContainer.initialize();
      
      // Create ads request
      const adsRequest = new google.ima.AdsRequest();
      adsRequest.adTagUrl = 'https://googleads.g.doubleclick.net/pagead/ads?ad_type=video&client=ca-video-pub-4968145218643279&videoad_start_delay=0&description_url=http%3A%2F%2Fwww.google.com&max_ad_duration=40000&adtest=on';
      
      // Set dimensions based on player size
      const playerRect = muxPlayer.getBoundingClientRect();
      adsRequest.linearAdSlotWidth = Math.floor(playerRect.width) || 640;
      adsRequest.linearAdSlotHeight = Math.floor(playerRect.height) || 360;
      adsRequest.nonLinearAdSlotWidth = Math.floor(playerRect.width) || 640;
      adsRequest.nonLinearAdSlotHeight = 150;

      // Request ads
      adsLoader.requestAds(adsRequest);
      
    } catch (error) {
      console.error('Error requesting ads:', error);
      onAdError();
    }
  }

  function onAdsManagerLoaded(adsManagerLoadedEvent) {
    try {
      // Get the ads manager
      const adsRenderingSettings = new google.ima.AdsRenderingSettings();
      adsRenderingSettings.restoreCustomPlaybackStateOnAdBreakComplete = true;
      
      adsManager = adsManagerLoadedEvent.getAdsManager(muxPlayer, adsRenderingSettings);

      // Add event listeners
      adsManager.addEventListener(google.ima.AdErrorEvent.Type.AD_ERROR, onAdError);
      adsManager.addEventListener(google.ima.AdEvent.Type.CONTENT_PAUSE_REQUESTED, onContentPauseRequested);
      adsManager.addEventListener(google.ima.AdEvent.Type.CONTENT_RESUME_REQUESTED, onContentResumeRequested);
      adsManager.addEventListener(google.ima.AdEvent.Type.ALL_ADS_COMPLETED, onAllAdsCompleted);
      adsManager.addEventListener(google.ima.AdEvent.Type.LOADED, onAdLoaded);
      adsManager.addEventListener(google.ima.AdEvent.Type.STARTED, onAdStarted);
      adsManager.addEventListener(google.ima.AdEvent.Type.COMPLETE, onAdComplete);

      // Get player dimensions
      const playerRect = muxPlayer.getBoundingClientRect();
      const width = Math.floor(playerRect.width) || 640;
      const height = Math.floor(playerRect.height) || 360;

      // Initialize and start ads manager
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
      // For non-linear ads, start content immediately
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
    console.error('Ad error:', adErrorEvent ? adErrorEvent.getError() : 'Unknown ad error');
    
    // Hide ad container completely
    adContainer.classList.remove('active');
    isAdPlaying = false;
    hasPlayedPreroll = true;
    
    // Clean up ads manager
    if (adsManager) {
      adsManager.destroy();
      adsManager = null;
    }
    
    // Resume content
    playContent();
  }

  function onContentPauseRequested() {
    console.log('Content pause requested');
    isAdPlaying = true;
    muxPlayer.pause();
    
    // Show ad container - make it visible and part of layout
    adContainer.classList.add('active');
  }

  function onContentResumeRequested() {
    console.log('Content resume requested');
    contentResumeRequested = true;
    isAdPlaying = false;
    hasPlayedPreroll = true;
    
    // Hide ad container - remove from layout completely
    adContainer.classList.remove('active');
    
    // Play content
    playContent();
  }

  function playContent() {
    try {
      muxPlayer.play().catch(function(error) {
        console.error('Error playing content:', error);
      });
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

  muxPlayer.addEventListener('resume', function() {
    if (adsManager && isAdPlaying) {
      adsManager.resume();
    }
  });

  // Handle window resize
  window.addEventListener('resize', function() {
    if (adsManager) {
      const playerRect = muxPlayer.getBoundingClientRect();
      const width = Math.floor(playerRect.width) || 640;
      const height = Math.floor(playerRect.height) || 360;
      adsManager.resize(width, height, google.ima.ViewMode.NORMAL);
    }
  });

  // Clean up on page unload
  window.addEventListener('beforeunload', function() {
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
}

.ad-container.active {
  display: flex !important;
  visibility: visible !important;
  opacity: 1 !important;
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

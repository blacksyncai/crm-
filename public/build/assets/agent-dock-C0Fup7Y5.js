import{r as S,j as a,c as kt}from"./index-Bk8vT4bD.js";import{u as Ht,A as Tt,m as Ne,a as Pt,b as _e}from"./arrow-up-CPkB0FwZ.js";import{S as Rt}from"./sparkles-CvoYp9px.js";import{c as Ke,X as zt,M as Ct,C as jt}from"./x-iMidCKxc.js";import"./_commonjsHelpers-CqkleIqs.js";const Xe={name:"copy",size:24,node:[["rect",{width:"14",height:"14",x:"8",y:"8",rx:"2",ry:"2",key:"17jyea"}],["path",{d:"M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2",key:"zix9uf"}]]};Xe.node;const Lt=Ke(Xe),$e={name:"square-check-big",size:24,node:[["path",{d:"M21 10.656V19a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h12.344",key:"2acyp4"}],["path",{d:"m9 11 3 3L22 4",key:"1pflzl"}]],aliases:["check-square"]};$e.node;const Mt=Ke($e);function Ve(t){let n=t;return()=>{n=n+1831565813|0;let i=Math.imul(n^n>>>15,1|n);return i=i+Math.imul(i^i>>>7,61|i)^i,((i^i>>>14)>>>0)/4294967296}}const Ft=t=>Math.min(1,Math.max(0,t));function Ee(t,n,i){const c=Ft((i-t)/(n-t));return c*c*(3-2*c)}function ge(t,n,i){const c=Math.max(i-Math.abs(t-n),0)/i;return Math.max(t,n)+c*c*i*.25}function Je(t){const n=Math.hypot(t[0],t[1],t[2])||1;return[t[0]/n,t[1]/n,t[2]/n]}function Qe(t,n){const i=new Float32Array(t*3),c=new Float32Array(t*3);for(let u=0;u<t;u++){const[p,g]=n(u);i.set(p,u*3),c.set(g,u*3)}return{pos:i,nor:c}}const xe=1,Nt=-1.1,oe=.05,ke=.16,ee=-.1;function $(t){const n=(t-.5)/.5;let i=0,c=0;if(Math.abs(n)<1){const g=Math.sqrt(1-n*n);i=.37*g*(1+.3*n),c=.42*g*(1+.2*n)}let u=0,p=0;if(t<.3){const g=ke+(ee-t)*1.9;u=-ge(-ge(ke,g,.16),-1,.3),p=ke+.14*Ee(ee,ee-.5,t)}return{rx:ge(i,u,.03),rz:ge(c,p,.03),cz:-.03+.07*Ee(-.1,.25,t),n:2+.6*Ee(ee-.05,ee-.55,t)}}function te(t,n){const{rx:i,rz:c,cz:u,n:p}=$(t),g=Math.cos(n),e=Math.sin(n),m=2/p;return[i*Math.sign(g)*Math.abs(g)**m,t,u+c*Math.sign(e)*Math.abs(e)**m]}function _t(t){const n=Ve(7),i=600,c=(xe-Nt)/i,u=new Float32Array(i);let p=0;for(let e=0;e<i;e++){const m=$(xe-e*c),w=$(xe-(e+1)*c),h=m.rx+m.rz+w.rx+w.rz,l=Math.hypot(c,(w.rx+w.rz-m.rx-m.rz)/2);p+=h*l,u[e]=p}const g=.004;return Qe(t,()=>{const e=n()*p;let m=0,w=i-1;for(;m<w;){const y=m+w>>1;u[y]<e?m=y+1:w=y}const h=xe-(m+n())*c,{rx:l,rz:r}=$(h),z=Math.max(l,r)||1;let x=0;for(let y=0;y<12;y++){x=n()*Math.PI*2;const P=Math.hypot(l*Math.sin(x),r*Math.cos(x));if(n()*z<=P)break}const H=te(h,x),L=te(h,x+g),f=te(h,x-g),R=te(h+g,x),I=te(h-g,x),_=[L[0]-f[0],L[1]-f[1],L[2]-f[2]],T=[R[0]-I[0],R[1]-I[1],R[2]-I[2]];let M=Je([_[1]*T[2]-_[2]*T[1],_[2]*T[0]-_[0]*T[2],_[0]*T[1]-_[1]*T[0]]);return H[0]*M[0]+(Math.max(0,h-.5)+.05)*M[1]+(H[2]-$(h).cz)*M[2]<0&&(M=[-M[0],-M[1],-M[2]]),H[1]+=oe,[H,M]})}const W={x:.15,y:oe+.47,halfWidth:.066,halfHeight:.02};function Ot(t){const n=Ve(83);return Qe(t,i=>{const c=i%2===0?1:-1;let u=0,p=0;do u=n()*2-1,p=n()*2-1;while(Math.abs(p)>(1-u*u)**.7);const g=c*(W.x+u*W.halfWidth),e=W.y+p*W.halfHeight+.012*u,{rx:m,rz:w,cz:h,n:l}=$(e-oe),z=(1-Math.min(.999,Math.abs(g)/m)**l)**(1/l),x=h+w*z+.006;return[[g,e,x],Je([g/(m*m),0,w*z/(w*w)])]})}const Dt=-.72,Bt=1,Ut=`
attribute vec3 aPos;
attribute vec3 aNor;
attribute vec3 aSeed;
attribute float aKind;  // 0: the surface. 1: an eye. 2: a halo ring. 3: an arm. 4: a hand.
attribute vec3 aArm;    // limbs only. x: how far along (0 shoulder..1 hand, or along a line/ring), y: around or across, z: which arm (0 right, 1 left)

uniform vec2 uCenter;
uniform vec2 uScale;
uniform float uSize;
uniform float uTime;

uniform vec2 uBody;     // yaw, pitch of the whole figure
uniform vec2 uHead;     // extra yaw, pitch of the head, bending at the neck
uniform float uRoll;    // sideways tilt of the head, bending at the neck
uniform vec3 uPointer;  // xy: where it is, in shape units; z: presence 0..1
uniform vec2 uRipple;   // seconds since it started, strength

uniform float uListen;
uniform float uThink;
uniform float uGrid;
uniform float uRows;
uniform float uBars;
uniform float uVoice;
uniform float uEyes;
uniform float uHalo;
uniform float uHaloStyle;   // which ring: see the HALO block
uniform float uSpeak;
uniform float uGlitch;
uniform float uSleep;
uniform float uShed;
uniform float uLevel;   // how loud the microphone is right now, 0..1
uniform vec2 uMouth;    // x: how open, 0..1, or below 0 when nothing drives it; y: width, 1 = neutral

uniform vec4 uArmA0;    // hand x, hand y, reach, bend
uniform vec4 uArmA1;
uniform vec4 uArmB0;    // line end x, line end y, line, ring
uniform vec4 uArmB1;
uniform vec4 uArmC0;    // dust, warm, occlude, -
uniform vec4 uArmC1;
uniform vec4 uRect0;    // the rectangle a ring goes round: left, top, right, bottom (y up)
uniform vec4 uRect1;
uniform vec4 uOcc;      // the rectangle the figure stands behind, same order
uniform vec2 uOccOn;    // x: how hidden the bust is inside it, y: the band limbs show in
uniform vec4 uHug;      // the rectangle the body pours itself round: left, top, right, bottom (y up)
uniform vec3 uHugOn;    // x: how far round the frame has grown, y: the scan line across it, z: the scan line's height
uniform vec3 uHugFlow;  // x: how much the frame is moving, 0 still..1 flowing; y: how far it has flowed; z: its corner radius
uniform float uPx;      // one CSS pixel, in shape units
uniform float uDpr;
uniform float uDensity; // light per grain; less when the figure is drawn small

varying float vAlpha;
varying vec3 vColor;

const float CAMERA = 5.0;
const float CHIN = ${oe.toFixed(3)};
const float HUG_CUT = ${Dt.toFixed(3)};
const float HUG_SINK = 0.3;
uniform float uHugGain;
const vec2 EYE = vec2(${W.x.toFixed(3)}, ${W.y.toFixed(3)});
const vec2 EYE_HALF = vec2(${W.halfWidth.toFixed(3)}, ${W.halfHeight.toFixed(3)});

float hash(float n) {
  return fract(sin(n * 12.9898) * 43758.5453);
}

vec2 roundRect(float s, vec4 r, float k) {
  vec2 c = vec2(r.x + r.z, r.y + r.w) * 0.5;
  vec2 h = max(vec2(r.z - r.x, r.y - r.w) * 0.5, vec2(0.0001));
  k = min(k, min(h.x, h.y));
  float sx = h.x - k;
  float sy = h.y - k;
  float arc = 1.5708 * k;
  float total = 4.0 * sx + 4.0 * sy + 4.0 * arc;
  float d = fract(s) * total;
  float e1 = sy;
  float e2 = e1 + arc;
  float e3 = e2 + 2.0 * sx;
  float e4 = e3 + arc;
  float e5 = e4 + 2.0 * sy;
  float e6 = e5 + arc;
  float e7 = e6 + 2.0 * sx;
  float e8 = e7 + arc;
  vec2 q = vec2(-h.x, -sy + d - e8);
  if (d < e1) q = vec2(-h.x, d);
  else if (d < e2) q = vec2(-sx, sy) + k * vec2(cos(3.1416 - (d - e1) / k), sin(3.1416 - (d - e1) / k));
  else if (d < e3) q = vec2(-sx + d - e2, h.y);
  else if (d < e4) q = vec2(sx, sy) + k * vec2(cos(1.5708 - (d - e3) / k), sin(1.5708 - (d - e3) / k));
  else if (d < e5) q = vec2(h.x, sy - (d - e4));
  else if (d < e6) q = vec2(sx, -sy) + k * vec2(cos(-(d - e5) / k), sin(-(d - e5) / k));
  else if (d < e7) q = vec2(sx - (d - e6), -h.y);
  else if (d < e8) q = vec2(-sx, -sy) + k * vec2(cos(-1.5708 - (d - e7) / k), sin(-1.5708 - (d - e7) / k));
  return c + q;
}

vec3 turn(vec3 v, vec2 by) {
  float cy = cos(by.x);
  float sy = sin(by.x);
  float cp = cos(by.y);
  float sp = sin(by.y);
  vec3 a = vec3(cy * v.x + sy * v.z, v.y, -sy * v.x + cy * v.z);
  return vec3(a.x, cp * a.y - sp * a.z, sp * a.y + cp * a.z);
}

void main() {
  vec3 n0 = normalize(aNor + 0.0001);

  float surface = 1.0 - step(0.5, aKind);
  float isEye = step(0.5, aKind) * (1.0 - step(1.5, aKind));
  float isRing = step(1.5, aKind) * (1.0 - step(2.5, aKind));
  float isTube = step(2.5, aKind) * (1.0 - step(3.5, aKind));
  float isHand = step(3.5, aKind);
  float isLimb = isTube + isHand;

  float hy = aPos.y - CHIN;                    // height above the chin
  float head = smoothstep(0.08, 0.26, hy);     // 1 on the head, 0 on the body
  float front = smoothstep(0.0, 0.6, n0.z);    // 1 on the side that faces out
  float around = atan(aPos.x, aPos.z);         // angle about the spine

  float glow = 0.0;
  float lift = 0.0;

  glow += uListen * head * front * 0.16;

  float reach = distance(aPos, vec3(0.0, CHIN + 0.5, 0.35));
  float ring = exp(-pow((reach - uRipple.x * 1.7) * 8.0, 2.0)) * exp(-uRipple.x * 2.2) * uRipple.y;
  glow += ring * 0.8;
  lift += ring * 0.05;

  float band = floor(hy * 10.0);
  float speed = (hash(band) - 0.5) * 5.0;
  float streak = pow(0.5 + 0.5 * sin(around * 2.0 + uTime * speed + hash(band + 7.0) * 6.283), 5.0);
  float climb = pow(0.5 + 0.5 * sin(aPos.y * 7.0 - uTime * 4.5), 10.0);
  glow += uThink * mix(climb * 0.55, streak * 1.1, head);
  lift += uThink * head * streak * 0.035 * (0.5 + aSeed.z);

  float lat = smoothstep(0.9, 1.0, abs(sin(hy * 22.0)));
  float lon = smoothstep(0.9, 1.0, abs(sin(around * 4.0 + uTime * 0.5)));
  glow += uGrid * max(lat, lon) * mix(0.35, 1.0, head) * 0.9;

  float row = floor(aPos.y * 14.0);
  float inked = step(fract(aPos.y * 14.0), 0.3) * step(0.12, hash(row + 3.0));
  float belowChin = CHIN - aPos.y;
  float pageHalf = max(
    0.4 * smoothstep(0.1, -0.05, belowChin),
    clamp(0.16 + (belowChin - 0.1) * 1.9, 0.2, 1.0)
  );
  float across = mix(aPos.x / (pageHalf * 1.8), around / 3.7, head) + 0.5;
  float text = inked * step(0.0, across) * step(across, 0.7 + 0.3 * hash(row));
  float page = mix(front, smoothstep(-0.45, 0.0, n0.z), head);
  float pass = min(fract(uTime * 0.28) / 0.6, 1.0);
  float beamY = 1.15 - pass * 2.4;
  float beam = exp(-pow((aPos.y - beamY) * 14.0, 2.0));
  float ink = mix(0.62, 0.34, head);
  glow += uRows * page * (text * smoothstep(beamY, beamY + 0.05, aPos.y) * ink + beam * 0.5);

  float cell = aPos.x * 8.0 + 0.5;
  float level = -1.0 + (0.45 + 0.55 * (0.5 + 0.5 * sin(uTime * 1.6 + hash(floor(cell)) * 6.283))) * 2.0;
  float inColumn = step(0.18, fract(cell));
  float cap = exp(-pow((aPos.y - level) * 18.0, 2.0));
  glow += uBars * front * inColumn * (step(aPos.y, level) * 0.4 + cap * 0.9);

  float heard = distance(vec3(abs(aPos.x), aPos.yz), vec3(0.34, CHIN + 0.5, 0.0));
  float spread = pow(0.5 + 0.5 * sin(heard * 26.0 - uTime * 6.0), 4.0) * exp(-heard * 0.9);
  float entry = exp(-heard * heard * 40.0);
  glow += uVoice * (spread * (1.1 + uLevel * 1.5) + entry * (0.4 + uLevel * 0.9));
  lift += uVoice * spread * uLevel * 0.08;

  float blinkAt = fract(uTime * 0.23);
  float shut = smoothstep(0.0, 0.03, blinkAt) * (1.0 - smoothstep(0.03, 0.09, blinkAt));
  float open = uEyes * (1.0 - 0.93 * shut);
  float stop = floor(fract(uTime * 0.42) * 5.0) / 4.0;
  float gaze = (stop - 0.5) * 0.05 * uEyes;
  vec3 home = aPos;
  if (isEye > 0.5) {
    home.y = EYE.y + (home.y - EYE.y) * open;
    home.x += gaze;
  }
  float eyeSide = sign(aPos.x - gaze + 0.0001);
  vec2 fromEye = vec2(abs(aPos.x - gaze) - EYE.x, aPos.y - EYE.y);
  vec2 eyeSq = EYE_HALF * EYE_HALF;
  float halo = exp(-(fromEye.x * fromEye.x / (3.2 * eyeSq.x) + fromEye.y * fromEye.y / (10.0 * eyeSq.y)));
  float drawn = open * exp(-(fromEye.x * fromEye.x / (2.0 * eyeSq.x) + fromEye.y * fromEye.y / (4.4 * eyeSq.y))) * front * head * surface;
  float lineX = clamp(fromEye.x, -EYE_HALF.x * 0.8, EYE_HALF.x * 0.8);
  float outer = smoothstep(EYE.x - 1.7 * EYE_HALF.x, EYE.x - 0.9 * EYE_HALF.x, abs(aPos.x - gaze));
  float bridge = exp(-(aPos.x * aPos.x / (0.5 * EYE.x * EYE.x) + fromEye.y * fromEye.y / (14.0 * eyeSq.y)));
  home.x += eyeSide * (lineX - fromEye.x) * drawn * 0.55 * outer;
  home.y -= fromEye.y * drawn * 0.55 * outer;
  glow += drawn * 0.7 + open * (halo * 0.45 + bridge * 0.22) * front * head * surface;
  lift -= open * halo * outer * front * head * 0.03;
  vec2 inEye = vec2(abs(aPos.x) - EYE.x, aPos.y - EYE.y) / EYE_HALF;
  float core = exp(-(inEye.x * inEye.x * 1.1 + inEye.y * inEye.y * 2.6));

  float spoken = step(0.0, uMouth.x);
  float babble = abs(sin(uTime * 7.0) * sin(uTime * 2.3 + 1.0)) * (0.6 + 0.4 * sin(uTime * 13.0));
  float mouthHalf = mix(0.21, 0.085 * mix(1.0, uMouth.y, 0.35), spoken);
  float mouthX = aPos.x / mouthHalf;
  float lips = max(0.0, 1.0 - abs(mouthX));
  float waveform = (0.01 + 0.075 * babble * abs(sin(aPos.x * 46.0 + uTime * 9.0))) * lips;
  float slit = (0.005 + 0.024 * max(uMouth.x, 0.0)) * max(0.0, 1.0 - mouthX * mouthX);
  float wave = mix(waveform, slit, spoken);
  float mouthY = abs(aPos.y - (CHIN + 0.3));
  glow += uSpeak * step(mouthY, wave) * front * surface * mix(1.3, 0.6, spoken);

  float slice = floor(aPos.y * 16.0);
  float beat = floor(uTime * 7.0);
  float slip = (hash(slice + beat * 1.7) - 0.5) * step(0.72, hash(slice * 3.1 + beat));
  home.x += uGlitch * slip * 0.22 * surface;
  glow += uGlitch * abs(slip) * 0.9;

  home *= 1.0 + uSleep * 0.012 * sin(uTime * 1.2);

  float leaving = uShed * step(aSeed.x, 0.32) * head * surface * smoothstep(0.1, 0.3, abs(aPos.x));
  float trip = fract(uTime * 0.25 + aSeed.y);
  home += leaving * 0.9 * vec3(
    sign(aPos.x) * trip * (0.5 + aSeed.z),
    trip * trip * 0.35 + (aSeed.z - 0.5) * trip * 0.3,
    (aSeed.x - 0.16) * trip
  );
  glow += leaving * (1.0 - trip) * 0.6;
  float fade = 1.0 - leaving * trip;

  float isDisc = step(0.5, uHaloStyle) * step(uHaloStyle, 1.5);
  float isComet = step(1.5, uHaloStyle) * step(uHaloStyle, 2.5);
  float isCrown = step(2.5, uHaloStyle);
  float ringTip = 0.22 - 0.02 * isDisc - 0.14 * isCrown;
  float ringSwing = uTime * (0.45 - 0.15 * isDisc - 0.2 * isComet - 0.15 * isCrown);
  vec3 ringAxis = vec3(sin(ringTip) * cos(ringSwing), cos(ringTip), sin(ringTip) * sin(ringSwing));
  vec3 ringU = normalize(cross(vec3(0.0, 1.0, 0.0), ringAxis));
  vec3 ringV = cross(ringAxis, ringU);
  vec3 ringC = vec3(0.0, CHIN + 1.17 + 0.04 * isDisc + 0.03 * isCrown + 0.015 * sin(uTime * 0.9), 0.0);
  float ringR = uHalo * (0.42 + 0.08 * isDisc - 0.15 * isCrown);
  float ringHalf = 0.016 + 0.08 * isDisc - 0.004 * isCrown;   // half the band's width
  float cometSpeed = 0.32;

  vec3 fromRing = aPos - ringC;
  float off = dot(fromRing, ringAxis);
  vec3 inPlane = fromRing - off * ringAxis;
  float gap = max(abs(length(inPlane) - ringR) - ringHalf, 0.0);
  float shine = exp(-(gap * gap + off * off) / 0.03);
  float castTail = pow(fract(atan(dot(inPlane, ringV), dot(inPlane, ringU)) / 6.283 - uTime * cometSpeed), 2.5);
  glow += uHalo * surface * shine * mix(0.45, 1.3 * castTail, isComet);

  float trail = 0.0;
  if (isRing > 0.5) {
    float angle = aSeed.x * 6.283;
    float across = aSeed.y * 2.0 - 1.0;              // -1 inner edge, 1 outer
    float run = fract(aSeed.x - uTime * cometSpeed);
    float tail = pow(run, 2.5);
    float width = ringHalf * mix(1.0, (0.25 + 1.5 * tail) * sqrt(smoothstep(1.0, 0.965, run)), isComet);
    float radius = ringR + uHalo * across * width;
    home = ringC
      + radius * (cos(angle) * ringU + sin(angle) * ringV)
      + ringAxis * (aSeed.z - 0.5) * 0.008;

    float body = 1.0 - across * across;
    float band = body * (0.7 + 0.2 * sin(angle - uTime * 1.1));
    float groove = smoothstep(-0.2, 0.3, sin(across * 11.0 + 1.0));
    float disc = (0.05 + 0.17 * groove) * (1.0 - 0.45 * aSeed.y) * smoothstep(1.0, 0.8, abs(across));
    float comet = body * (0.04 + 1.5 * tail);
    float crown = body * (0.8 + 0.15 * sin(uTime * 1.6));
    trail = uHalo * mix(mix(mix(band, disc, isDisc), comet, isComet), crown, isCrown);

    vec2 inHead = vec2(home.x / 0.48, (home.y - CHIN - 0.52) / 0.56);
    float hidden = smoothstep(0.02, -0.06, home.z) * smoothstep(1.0, 0.86, dot(inHead, inHead));
    trail *= (1.0 - hidden) * mix(0.55, 1.0, smoothstep(-0.3, 0.2, home.z));
  }

  float side = aArm.z;
  float sx = 1.0 - 2.0 * side;
  vec4 armA = mix(uArmA0, uArmA1, side);
  vec4 armB = mix(uArmB0, uArmB1, side);
  vec4 armC = mix(uArmC0, uArmC1, side);
  vec4 armR = mix(uRect0, uRect1, side);
  vec2 shoulder = turn(vec3(sx * 0.8, CHIN - 0.66, 0.0), uBody).xy;
  vec2 restHand = shoulder + vec2(sx * 0.12, -1.1);
  vec2 hand = mix(restHand, armA.xy, armA.z);
  vec2 limb = hand - shoulder;
  float reachLen = max(length(limb), 0.0001);
  vec2 outward = vec2(-limb.y, limb.x) / reachLen * sx;
  vec2 elbow = (shoulder + hand) * 0.5 + outward * mix(0.06, armA.w, armA.z) * reachLen;
  float along = aArm.x;
  vec2 spine = mix(mix(shoulder, elbow, along), mix(elbow, hand, along), along);
  vec2 heading = normalize(mix(elbow - shoulder, hand - elbow, along) + 0.00001);
  vec2 sideways = vec2(-heading.y, heading.x);
  float phi = aArm.y * 6.283;
  float girth = mix(0.075, 0.05, along);
  vec3 tubeP = vec3(spine + sideways * cos(phi) * girth, 0.05 + sin(phi) * girth);
  vec3 tubeN = vec3(sideways * cos(phi), sin(phi));

  vec3 knotDir = normalize(aSeed - 0.5 + 0.0001);
  vec3 knot = knotDir * 0.05 * pow(aArm.y, 0.33);
  vec2 handP = hand + knot.xy;
  float dusty = step(0.45, aSeed.x) * armC.x;
  float lineW = smoothstep(along * 0.5, along * 0.5 + 0.5, armB.z) * (1.0 - dusty);
  vec2 run = armB.xy - hand;
  vec2 runN = vec2(-run.y, run.x) / max(length(run), 0.0001);
  float glowGrain = step(aSeed.z, 0.25);
  vec2 lineP = hand + run * along + runN * (aArm.y - 0.5) * uPx * mix(2.2, 16.0, glowGrain);
  float ringW = smoothstep(along * 0.6, along * 0.6 + 0.4, armB.w);
  vec2 ringP = roundRect(along + 0.01 * sin(uTime * 0.6), armR, 10.0 * uPx)
    + (vec2(aArm.y, aSeed.z) - 0.5) * uPx * 4.0;
  float age = fract(uTime * 1.3 + aSeed.y * 5.0);
  vec2 puff = (vec2(aSeed.z, aArm.y) - 0.5) * 2.0;
  vec2 dustP = hand + (puff * 14.0 + vec2(-22.0, 12.0) * age) * age * uPx;
  vec2 extP = mix(mix(handP, lineP, lineW), ringP, ringW);
  extP = mix(extP, dustP, dusty);

  vec3 drift = vec3(
    sin(uTime * (0.5 + aSeed.x) + aSeed.y * 6.283),
    cos(uTime * (0.4 + aSeed.y) + aSeed.z * 6.283),
    sin(uTime * (0.45 + aSeed.z) + aSeed.x * 6.283)
  );
  vec3 p = home + (drift * 0.007 + n0 * lift) * surface;

  float bend = smoothstep(-0.05, 0.3, hy);
  vec3 pivot = vec3(0.0, CHIN + 0.02, 0.0);
  p = turn(p - pivot, uHead * bend);
  vec3 n = turn(n0, uHead * bend);
  float cr = cos(uRoll * bend);
  float sr = sin(uRoll * bend);
  p = vec3(cr * p.x - sr * p.y, sr * p.x + cr * p.y, p.z) + pivot;
  n = vec3(cr * n.x - sr * n.y, sr * n.x + cr * n.y, n.z);
  p = turn(p, uBody);
  n = turn(n, uBody);

  vec3 limbP = mix(tubeP + vec3(drift.xy * 0.004, 0.0), vec3(extP, knot.z * (1.0 - max(lineW, ringW))), isHand) + aPos;
  p = mix(p, limbP, isLimb);
  n = mix(n, mix(tubeN, knotDir, isHand), isLimb);

  const float FILLET_X = 0.4;
  const float FILLET_Y = 0.26;
  const float BUST_HALF = 1.1;
  float filletU = clamp(1.0 - (p.y - HUG_CUT) / FILLET_Y, 0.0, 1.0);
  float flare = FILLET_X * (1.0 - sqrt(1.0 - filletU * filletU));
  p.x *= 1.0 + flare / BUST_HALF * surface * (1.0 - isLimb) * uHugOn.x;

  float persp = CAMERA / (CAMERA - p.z);
  vec2 screen = p.xy * persp;

  float hugPick = fract(aSeed.x * 17.3 + aSeed.y * 5.1);
  float hugGrain = surface * max(step(aPos.y, HUG_CUT - HUG_SINK), step(hugPick, 0.26));
  vec2 hugMid = vec2(uHug.x + uHug.z, uHug.y + uHug.w) * 0.5;
  vec2 hugHalf = max(vec2(uHug.z - uHug.x, uHug.y - uHug.w) * 0.5, vec2(0.0001));
  float hugK = min(uHugFlow.z, min(hugHalf.x, hugHalf.y));
  float hugPer = 4.0 * (hugHalf.x - hugK) + 4.0 * (hugHalf.y - hugK) + 6.2832 * hugK;
  float hugTop = ((hugHalf.y - hugK) + 1.5708 * hugK + (hugHalf.x - hugK)) / hugPer;
  float hugTurn = fract(aSeed.y * 3.7 + aSeed.z);
  float hugGo = clamp(uHugOn.x * 1.6 - hugTurn * 0.6, 0.0, 1.0);
  float hugSide = mix(-1.0, 1.0, step(0.0, aPos.x));
  float hugFrom = clamp(abs(aPos.x) / (hugPer * 0.5), 0.0, 1.0);
  float hugTo = fract(abs(aSeed.x - 0.5) * 2.0 + uHugFlow.y * 0.016);
  float hugFar = mix(hugFrom, hugTo, smoothstep(0.25, 1.0, hugGo));
  float hugW = hugGrain * smoothstep(0.0, 0.3, hugGo);
  float hugSoft = step(aSeed.z, 0.4);
  vec2 hugJit = vec2(sin(aSeed.y * 91.7), cos(aSeed.y * 57.3)) * fract(aSeed.z * 7.31);
  vec2 hugP = roundRect(hugTop + hugSide * hugFar * 0.5, uHug, uHugFlow.z);
  vec2 hugQ = (hugP - hugMid) / hugHalf;
  float hugUpright = step(abs(hugQ.y), abs(hugQ.x));
  vec2 hugIn = -mix(vec2(0.0, sign(hugQ.y)), vec2(sign(hugQ.x), 0.0), hugUpright);
  hugIn *= mix(1.0, 0.0, (1.0 - hugUpright) * step(0.0, hugQ.y));
  float hugDeep = fract(aSeed.z * 23.7);
  hugDeep *= hugDeep;
  hugP += (hugJit * mix(1.4, mix(3.5, 7.0, uHugFlow.x), hugSoft) + drift.xy * 1.2 * uHugFlow.x
    + hugIn * hugSoft * hugDeep * mix(16.0, 24.0, uHugFlow.x)) * uPx;
  float scanW = uHugOn.y * step(0.84, aSeed.z);
  float scanWake = step(aSeed.y, 0.45) * fract(aSeed.y * 13.7);
  vec2 scanP = vec2(mix(uHug.x, uHug.z, fract(aSeed.x * 3.0 + aSeed.y)), uHugOn.z)
    + vec2(0.0, (hugJit.y * 1.2 + scanWake * 30.0) * uPx);
  hugP = mix(hugP, scanP, scanW);
  screen = mix(screen, hugP, hugW);

  vec2 away = screen - uPointer.xy;
  float near = exp(-dot(away, away) * 14.0) * uPointer.z * (1.0 - isLimb);
  screen += normalize(away + 0.0001) * near * 0.09;

  gl_Position = vec4(uCenter + screen * uScale, 0.0, 1.0);

  vec3 toCamera = normalize(vec3(-p.xy, CAMERA - p.z));
  float facing = dot(n, toCamera);
  float rim = pow(1.0 - clamp(abs(facing), 0.0, 1.0), 2.4);
  float key = max(dot(n, normalize(vec3(-0.5, 0.8, 0.55))), 0.0);
  float bounce = max(dot(n, normalize(vec3(0.0, -0.85, 0.5))), 0.0);
  float light = 0.07 + 0.45 * key * key + 1.1 * rim + 0.7 * pow(bounce, 3.0);
  light *= 1.0 - 0.3 * max(max(uGrid, uRows), max(uBars, max(uThink, max(uVoice, uEyes))));
  light += glow + near * 0.45;
  light = mix(light, 0.8 * open * core, isEye);
  light *= mix(1.0, 0.3 + 0.14 * sin(uTime * 1.2), uSleep);
  light *= fade;
  light *= mix(0.1, 1.0, smoothstep(-0.2, 0.15, facing));
  float hemY = mix(aPos.y, mix(tubeP.y, hand.y, isHand), isLimb);
  float hem = smoothstep(-1.0, -0.3, hemY);
  hem = mix(hem, smoothstep(-0.92, -0.62, hemY), uRows);
  float heldDepth = (HUG_CUT - p.y) / HUG_SINK;
  float heldOval = length(vec2(p.x / (BUST_HALF + FILLET_X), max(heldDepth, 0.0)));
  float heldHem = mix(mix(0.6, 1.0, smoothstep(HUG_CUT, HUG_CUT + 0.3, hemY)),
    0.6 * (1.0 - smoothstep(0.15, 1.0, heldOval)), step(0.0, heldDepth));
  hem = mix(hem, max(hem * step(heldDepth, 0.0), heldHem), uHugOn.x * surface);
  float reaching = smoothstep(0.0, 0.25, armA.z);
  light *= mix(hem, mix(hem, 1.0, armA.z) * reaching, isLimb);
  light *= 0.85 + 0.15 * sin(uTime * 1.3 + aSeed.x * 40.0);
  light = mix(light, trail, isRing);
  light *= mix(uDensity, 1.0, isHand);
  float lineLight = mix(0.85, 0.16, glowGrain);
  float ringLight = 0.42 + 0.2 * sin(uTime * 2.2 + along * 18.0);
  float handLight = mix(light * 0.22, mix(lineLight, ringLight, ringW), max(lineW, ringW));
  handLight = mix(handLight, (1.0 - age) * 0.75, dusty);
  light = mix(light, handLight, isHand);

  float hugDense = clamp(hugPer / uPx / 2400.0, 0.3, 1.8) * uHugGain;
  float hugLight = (0.3 + 0.18 * uHugFlow.x * sin(hugFar * 16.0 - uHugFlow.y * 2.2)) * mix(1.0, 0.3 * (1.0 - hugDeep), hugSoft) * hugDense;
  hugLight *= mix(1.0, smoothstep(0.0, 0.05, hugTo) * smoothstep(1.0, 0.95, hugTo), uHugFlow.x);
  hugLight = mix(0.5, hugLight, smoothstep(0.5, 1.0, hugGo));
  hugLight = mix(hugLight, mix(0.5, 0.16 * (1.0 - scanWake), step(0.001, scanWake)), scanW);
  float hugUnder = (1.0 - hugUpright) * step(0.0, hugQ.y)
    * smoothstep(BUST_HALF + FILLET_X + 0.1, BUST_HALF - 0.1, abs(hugP.x)) * (1.0 - scanW);
  hugLight *= 1.0 - 0.85 * hugUnder;
  light = mix(light, hugLight, hugW);

  float inside = step(uOcc.x, screen.x) * step(screen.x, uOcc.z) * step(uOcc.w, screen.y) * step(screen.y, uOcc.y);
  vec4 core4 = uOcc + vec4(uOccOn.y, -uOccOn.y, -uOccOn.y, uOccOn.y);
  float deep = step(core4.x, screen.x) * step(screen.x, core4.z) * step(core4.w, screen.y) * step(screen.y, core4.y);
  light *= 1.0 - mix(inside * uOccOn.x * (1.0 - hugW), deep * armC.z, isLimb);

  vColor = mix(vec3(1.0), vec3(1.0, 0.72, 0.44), armC.y * isHand);

  float bodySize = max(1.0, uSize * (0.8 + 0.7 * light) * persp * (0.75 + 0.5 * aSeed.y) * (1.0 + isRing * (1.0 + 3.0 * isDisc)));
  float fxSize = uDpr * (1.0 + 0.8 * aSeed.y);
  gl_PointSize = mix(bodySize, max(bodySize, fxSize), isHand * max(max(lineW, ringW), dusty));
  gl_PointSize = mix(gl_PointSize, fxSize, hugW);
  vAlpha = clamp(light, 0.0, 1.0);
}
`,It=`
precision mediump float;
varying float vAlpha;
varying vec3 vColor;

void main() {
  float d = length(gl_PointCoord - 0.5);
  float a = smoothstep(0.5, 0.25, d) * vAlpha;
  gl_FragColor = vec4(vColor * a, a);
}
`,Oe={listening:"uListen",thinking:"uThink",research:"uGrid",review:"uRows",analyse:"uBars",voice:"uVoice",reading:"uEyes",halo:"uHalo",speaking:"uSpeak",error:"uGlitch",asleep:"uSleep",streaming:"uShed"},De={listening:{yaw:0,pitch:.16,roll:0,follow:.5},thinking:{yaw:.34,pitch:-.16,roll:0,follow:.15},voice:{yaw:0,pitch:.05,roll:.12,follow:.2},reading:{yaw:0,pitch:.1,roll:0,follow:.45},halo:{yaw:0,pitch:-.06,roll:0,follow:.6},error:{yaw:0,pitch:.04,roll:-.1,follow:.3},asleep:{yaw:0,pitch:.34,roll:.1,follow:0},streaming:{yaw:.25,pitch:-.04,roll:0,follow:.3}},Be={yaw:0,pitch:0,roll:0,follow:1};function Ue(t,n,i){const c=t.createShader(n);return c?(t.shaderSource(c,i),t.compileShader(c),t.getShaderParameter(c,t.COMPILE_STATUS)?c:null):null}const X=(t,n,i)=>Math.min(i,Math.max(n,t));function Yt(t,{reduced:n,pointer:i,level:c,rig:u,mouth:p,density:g}){const e=t.getContext("webgl",{alpha:!0,antialias:!1,premultipliedAlpha:!0});if(!e)return null;const m=Ue(e,e.VERTEX_SHADER,Ut),w=Ue(e,e.FRAGMENT_SHADER,It),h=e.createProgram();if(!m||!w||!h||(e.attachShader(h,m),e.attachShader(h,w),e.linkProgram(h),!e.getProgramParameter(h,e.LINK_STATUS)))return null;e.useProgram(h);const l=g??(window.innerWidth<640?3e4:7e4),r=2400,z=18e3,x=3600,H=5e3,L=2*(x+H),f=l+r+z+L,R=l+r+z,I=_t(l),_=Ot(r),T={pos:new Float32Array(f*3),nor:new Float32Array(f*3)};T.pos.set(I.pos),T.pos.set(_.pos,l*3),T.nor.set(I.nor),T.nor.set(_.nor,l*3);for(let o=l+r;o<R;o++)T.pos[o*3+1]=oe+.86,T.nor[o*3+1]=1;const M=new Float32Array(f);M.fill(1,l,l+r),M.fill(2,l+r,R);const s=new Float32Array(f*3);for(let o=0;o<2;o++){const d=R+o*(x+H);for(let E=0;E<x+H;E++){const b=d+E,j=E>=x;M[b]=j?4:3,s[b*3]=j?(E-x+Math.random())/H:Math.random(),s[b*3+1]=Math.random(),s[b*3+2]=o;const k=Math.random()*Math.PI*2;T.nor[b*3]=Math.cos(k),T.nor[b*3+1]=Math.sin(k)}}const y=new Float32Array(f*3),P=new Float32Array(f*3),v=new Float32Array(f*3),B=new Float32Array(f),ae=new Float32Array(f*3);for(let o=0;o<f;o++){B[o]=14+Math.random()*26;for(let d=0;d<3;d++)ae[o*3+d]=Math.random()}if(P.set(T.nor),n)y.set(T.pos);else for(let o=0;o<f*3;o++)y[o]=(Math.random()-.5)*6;const G=(o,d,E,b=3)=>{const j=e.createBuffer(),k=e.getAttribLocation(h,o);return e.bindBuffer(e.ARRAY_BUFFER,j),e.bufferData(e.ARRAY_BUFFER,d,E),e.enableVertexAttribArray(k),e.vertexAttribPointer(k,b,e.FLOAT,!1,0,0),j},tt=G("aPos",y,e.DYNAMIC_DRAW);G("aNor",P,e.STATIC_DRAW),G("aSeed",ae,e.STATIC_DRAW),G("aKind",M,e.STATIC_DRAW,1),G("aArm",s,e.STATIC_DRAW);const A=o=>e.getUniformLocation(h,o),ot=A("uCenter"),at=A("uScale"),nt=A("uSize"),st=A("uTime"),it=A("uBody"),rt=A("uHead"),lt=A("uRoll"),ct=A("uPointer"),ut=A("uRipple"),ht=A("uLevel"),ft=A("uMouth"),dt=A("uHaloStyle"),V=["uArmA0","uArmA1","uArmB0","uArmB1","uArmC0","uArmC1","uRect0","uRect1"].map(A),mt=A("uOcc"),He=A("uOccOn"),pt=A("uHug"),Te=A("uHugOn"),Pe=A("uHugFlow");let Re=0;const gt=A("uHugGain"),xt=A("uPx"),yt=A("uDpr"),wt=A("uDensity"),ne=Object.keys(Oe),vt=ne.map(o=>A(Oe[o])),se=ne.map(()=>0);e.disable(e.DEPTH_TEST),e.enable(e.BLEND),e.blendFunc(e.ONE,e.ONE_MINUS_SRC_ALPHA),e.clearColor(0,0,0,0);let ie="idle",D={width:0,height:0,cx:0,cy:0,unit:100},J=1,re=0,le=0,ce=0,ue=0,K=1,he=0,fe=0,we=0,ve=0,be=0,Se=100,ze=0,de=0;const bt=o=>{const d=Math.exp(-o*7),E=T.pos;for(let U=0;U<f;U++){const pe=B[U]*o;for(let Y=U*3,Et=Y+3;Y<Et;Y++){const Fe=(v[Y]+(E[Y]-y[Y])*pe)*d;v[Y]=Fe,y[Y]+=Fe*o}}const b=Math.min(1,o*2.6);ne.forEach((U,pe)=>{se[pe]+=((ie===U?1:0)-se[pe])*b});const j=De[ie]??Be;le+=(j.yaw-le)*b,ce+=(j.pitch-ce)*b,ue+=(j.roll-ue)*b,K+=(j.follow-K)*b;const k=ie==="voice"?X(c.current,0,1):0;de+=(k-de)*Math.min(1,o*(k>de?20:6));const{x:F,y:O,on:N}=i.current,q=t.getBoundingClientRect(),C=(F-q.left-D.cx)/D.unit,me=-(O-q.top-D.cy)/D.unit;if(be+=((N?1:0)-be)*Math.min(1,o*5),N){const U=Math.min(1,o*12);we+=(C-we)*U,ve+=(me-ve)*U}const Me=Math.min(1,o*3);he+=((N?X(C/3.5,-1,1):0)-he)*Me,fe+=((N?X(-me/3,-1,1):0)-fe)*Me,Se+=o},St=()=>{const o=u==null?void 0:u.current;o&&(D.cx=o.x,D.cy=o.y,D.unit=Math.max(1,o.u));const{width:d,height:E,cx:b,cy:j,unit:k}=D;e.uniform2f(ot,b/d*2-1,1-j/E*2),e.uniform2f(at,k*2/d,k*2/E),e.uniform1f(nt,Math.max(1,k*.0052)*J),e.uniform1f(xt,1/k),e.uniform1f(yt,J),e.uniform1f(wt,X((k/150)**.9,.16,1));const F=N=>(N-b)/k,O=N=>-(N-j)/k;if(!o){for(const N of V)e.uniform4f(N,0,0,0,0);e.uniform2f(He,0,0),e.uniform3f(Te,0,0,0),e.uniform3f(Pe,0,0,14/k);return}["r","l"].forEach((N,q)=>{const C=me=>o[N+me]??0;e.uniform4f(V[q],F(C("Hx")),O(C("Hy")),C("Reach"),C("Bend")),e.uniform4f(V[2+q],F(C("Ex")),O(C("Ey")),C("Line"),C("Ring")),e.uniform4f(V[4+q],C("Dust"),C("Warm"),C("Occlude"),0),e.uniform4f(V[6+q],F(C("RectL")),O(C("RectT")),F(C("RectR")),O(C("RectB")))}),e.uniform4f(mt,F(o.occL),O(o.occT),F(o.occR),O(o.occB)),e.uniform2f(He,o.occOn,o.occInset/k),e.uniform4f(pt,F(o.hugL),O(o.hugT),F(o.hugR),O(o.hugB)),e.uniform3f(Te,o.hug,o.hugScan,O(o.hugScanY)),e.uniform3f(Pe,o.hugFlow??0,Re,(o.hugRad??14)/k),e.uniform1f(gt,Bt)},Q=()=>{if(!D.width)return;e.clear(e.COLOR_BUFFER_BIT),St(),e.uniform1f(st,re);const o=u==null?void 0:u.current;e.uniform2f(rt,le+he*.5*K+((o==null?void 0:o.yaw)??0),ce+fe*.24*K+((o==null?void 0:o.pitch)??0)),e.uniform2f(it,he*.12*K+Math.sin(re*.4)*.05,fe*.05*K+Math.sin(re*.31)*.02),e.uniform1f(lt,ue+((o==null?void 0:o.roll)??0)),e.uniform1f(ht,de);const d=p==null?void 0:p.current;e.uniform2f(ft,d?X(d.open,0,1):-1,d?d.wide:1),e.uniform3f(ct,we,ve,be),e.uniform2f(ut,Se,ze),vt.forEach((E,b)=>e.uniform1f(E,se[b])),e.bindBuffer(e.ARRAY_BUFFER,tt),e.bufferSubData(e.ARRAY_BUFFER,0,y),e.drawArrays(e.POINTS,0,f)};let Z=0,Ae=0;const Ce=o=>{var E;const d=Math.min(.033,(o-Ae)/1e3);Ae=o,re+=d,Re+=d*X(((E=u==null?void 0:u.current)==null?void 0:E.hugFlow)??0,0,1),bt(d),Q(),Z=requestAnimationFrame(Ce)},At=()=>{Z||n||(Ae=performance.now(),Z=requestAnimationFrame(Ce))},je=()=>{cancelAnimationFrame(Z),Z=0},Le=new IntersectionObserver(([o])=>o.isIntersecting?At():je());return Le.observe(t),{setState(o){if(ie=o,!n)return;ne.forEach((E,b)=>se[b]=o===E?1:0);const d=De[o]??Be;le=d.yaw,ce=d.pitch,ue=d.roll,Q()},setHaloStyle(o){e.uniform1f(dt,o),n&&Q()},ripple(o){n||(Se=0,ze=o)},refresh(){Q()},pulse(){if(n)return;const o=T.nor;for(let d=0;d<f;d++){const E=.5+Math.random()*1.1;for(let b=d*3,j=b+3;b<j;b++)v[b]+=o[b]*E}},setFrame(o,d,E,b,j){J=Math.min(window.devicePixelRatio||1,2);const k=Math.max(1,Math.round(o*J)),F=Math.max(1,Math.round(d*J));(t.width!==k||t.height!==F)&&(t.width=k,t.height=F,e.viewport(0,0,k,F)),D={width:o,height:d,cx:E,cy:b,unit:j},n&&Q()},destroy(){je(),Le.disconnect()}}}const Ze="(prefers-reduced-motion: reduce)";function Wt(t){const n=window.matchMedia(Ze);return n.addEventListener("change",t),()=>n.removeEventListener("change",t)}function Gt(){return S.useSyncExternalStore(Wt,()=>window.matchMedia(Ze).matches,()=>!1)}const qt=2.25;function Kt({state:t="idle",level:n,followCursor:i=!0,className:c,density:u}){const p=S.useRef(null),g=S.useRef(null),e=S.useRef(null),m=S.useRef({x:0,y:0,on:!1}),w=S.useRef(0),h=Gt();S.useEffect(()=>{const r=p.current,z=g.current;if(!r||!z)return;const x=Yt(r,{reduced:h,pointer:m,level:w,density:u});if(!x)return;e.current=x,x.setState(t);const H=()=>{const f=r.getBoundingClientRect(),R=z.getBoundingClientRect();!f.width||!f.height||x.setFrame(f.width,f.height,R.left-f.left+R.width/2,R.top-f.top+R.height/2,R.height/qt)},L=new ResizeObserver(H);return L.observe(r),L.observe(z),H(),()=>{L.disconnect(),x.destroy(),e.current=null}},[h,u]),S.useEffect(()=>{var r;(r=e.current)==null||r.setState(t)},[t,h]),S.useEffect(()=>{if(t!=="voice"){w.current=0;return}if(n!==void 0){w.current=n;return}let r=0;const z=performance.now(),x=H=>{const L=(H-z)/1e3,f=Math.max(0,Math.sin(L*1.3))**.4,R=.5+.5*Math.sin(L*17+Math.sin(L*5.3)*2);w.current=.12+.55*f*R,r=requestAnimationFrame(x)};return r=requestAnimationFrame(x),()=>cancelAnimationFrame(r)},[t,n]);const l=i&&t==="idle";return S.useEffect(()=>{l||(m.current={...m.current,on:!1})},[l]),a.jsx("div",{className:`overflow-hidden bg-black ${c??"relative h-[560px] w-full"}`,onPointerMove:r=>{r.pointerType!=="touch"&&(m.current={x:r.clientX,y:r.clientY,on:l})},onPointerLeave:()=>{m.current={...m.current,on:!1}},children:a.jsxs("div",{className:"relative h-full w-full",children:[a.jsx("canvas",{ref:p,"aria-hidden":!0,className:"pointer-events-none absolute inset-0 h-full w-full"}),a.jsx("div",{className:"absolute inset-0 grid place-items-center",children:a.jsx("div",{ref:g,className:"h-[80%] w-full"})})]})})}const Ie="ws-agent-thread",et=()=>{var t;return((t=document.querySelector('meta[name="csrf-token"]'))==null?void 0:t.content)??""},ye=()=>Math.random().toString(36).slice(2,10),Ye=typeof navigator<"u"&&/Mac|iPhone|iPad/.test(navigator.platform);async function We(t,n){const i=await fetch(t,{method:"POST",credentials:"same-origin",headers:{Accept:"application/json","Content-Type":"application/json","X-CSRF-TOKEN":et(),"X-Requested-With":"XMLHttpRequest"},body:JSON.stringify(n)}),c=await i.json().catch(()=>({}));if(i.status===429)throw new Error("Give me a few seconds: too many requests in a row.");if(!i.ok&&!c.reply)throw new Error(c.message||"Something went wrong. Try again.");return c}const Xt={idle:"Ready",listening:"Listening",thinking:"Thinking",analyse:"Going through your CRM",review:"Writing",speaking:"Answering",error:"Something went wrong"};function $t({config:t}){const[n,i]=S.useState(!1),[c,u]=S.useState(!1),[p,g]=S.useState(""),[e,m]=S.useState(!1),[w,h]=S.useState("idle"),[l,r]=S.useState(()=>{try{return JSON.parse(sessionStorage.getItem(Ie)||"[]")}catch{return[]}}),z=S.useRef(null),x=S.useRef(null),H=S.useRef(null),L=Ht();S.useEffect(()=>{try{sessionStorage.setItem(Ie,JSON.stringify(l.slice(-30)))}catch{}},[l]),S.useEffect(()=>{var s;(s=z.current)==null||s.scrollTo({top:z.current.scrollHeight,behavior:L?"auto":"smooth"})},[l,e,L]),S.useEffect(()=>{const s=P=>{(P.metaKey||P.ctrlKey)&&!P.shiftKey&&P.key.toLowerCase()==="j"?(P.preventDefault(),i(v=>!v)):P.key==="Escape"&&n&&i(!1)};window.addEventListener("keydown",s);const y=()=>i(!0);return window.addEventListener("ws-agent-open",y),()=>{window.removeEventListener("keydown",s),window.removeEventListener("ws-agent-open",y)}},[n]),S.useEffect(()=>{n&&(u(!0),requestAnimationFrame(()=>{var s;return(s=x.current)==null?void 0:s.focus()}))},[n]);const f=(s,y)=>{H.current&&clearTimeout(H.current),h(s),H.current=setTimeout(()=>h("idle"),y)},R=async(s,y="ask")=>{if(e)return;const P=s.trim();if(!(y==="ask"&&!P)){r(v=>[...v,{id:ye(),from:"me",text:y==="brief"?"What needs my attention?":P}]),g(""),m(!0),H.current&&clearTimeout(H.current),h(y==="brief"||/attention|brief|focus|today|priorit/i.test(P)?"analyse":/email|draft|write/i.test(P)?"review":"thinking");try{const v=y==="brief"?await We(t.briefUrl,{}):await We(t.askUrl,{message:P}),B={id:ye(),from:"agent",text:String(v.reply||"")},ae=v.type==="brief"?{...B,type:"brief",sections:v.sections||[]}:v.type==="draft"?{...B,type:"draft",draft:v.draft}:v.type==="task"?{...B,type:"task",task:v.task}:{...B,type:v.type==="error"?"error":"answer"};r(G=>[...G,ae]),f(v.type==="error"?"error":"speaking",v.type==="error"?2600:2400)}catch(v){r(B=>[...B,{id:ye(),from:"agent",type:"error",text:v instanceof Error?v.message:"Something went wrong."}]),f("error",2600)}finally{m(!1)}}},I=s=>{g(s),!e&&(H.current&&clearTimeout(H.current),h(s.trim()?"listening":"idle"))},_=async s=>{try{if(!(await fetch(t.tasksUrl,{method:"POST",credentials:"same-origin",headers:{Accept:"application/json","Content-Type":"application/json","X-CSRF-TOKEN":et(),"X-Requested-With":"XMLHttpRequest"},body:JSON.stringify({title:s.task.title,due:s.task.due,organization_id:s.task.organization_id})})).ok)throw new Error;r(P=>P.map(v=>v.id===s.id?{...v,done:"added"}:v)),f("speaking",1200)}catch{r(y=>[...y,{id:ye(),from:"agent",type:"error",text:"That task was not added. Try again from the Tasks board."}]),f("error",2600)}},T=s=>{try{sessionStorage.setItem("ws-agent-draft",JSON.stringify({path:new URL(s.lead_url,location.origin).pathname,to:s.to,subject:s.subject,body:s.body}))}catch{}location.assign(s.lead_url+"#agent-draft")},M=[{label:"What needs my attention?",act:()=>R("","brief")},{label:"Draft a follow-up email…",act:()=>{var s;g("Draft a follow-up email to "),(s=x.current)==null||s.focus()}},{label:"Remind me to…",act:()=>{var s;g("Remind me tomorrow to "),(s=x.current)==null||s.focus()}}];return a.jsxs(a.Fragment,{children:[a.jsx(Tt,{children:!n&&a.jsxs(Ne.button,{type:"button",className:"ws-agent-fab",onClick:()=>i(!0),"aria-label":`Open the agent (${Ye?"⌘":"Ctrl"}+J)`,title:`Agent · ${Ye?"⌘":"Ctrl"}+J`,initial:{opacity:0,scale:.6},animate:{opacity:1,scale:1},exit:{opacity:0,scale:.6},transition:{type:"spring",stiffness:380,damping:26},children:[a.jsx("span",{className:"ws-agent-orb","aria-hidden":"true"}),a.jsx(Rt,{size:18,strokeWidth:1.8,"aria-hidden":"true"})]},"agent-fab")}),c&&a.jsxs(Ne.section,{className:"ws-agent-panel",role:"dialog","aria-label":"Agent","aria-hidden":!n,initial:!1,animate:n?{opacity:1,y:0,scale:1,pointerEvents:"auto"}:{opacity:0,y:24,scale:.96,pointerEvents:"none"},transition:{type:"spring",stiffness:340,damping:30},style:{visibility:n?"visible":"hidden"},children:[a.jsxs("div",{className:"ws-agent-stage",children:[n&&a.jsx(Kt,{state:w,density:16e3,className:"absolute inset-0"}),a.jsxs("header",{className:"ws-agent-head",children:[a.jsxs("div",{children:[a.jsx("b",{children:"Agent"}),a.jsxs("span",{"aria-live":"polite",children:[a.jsx("i",{className:"ws-agent-dot is-"+w}),Xt[w]??"Working"]})]}),a.jsx("button",{type:"button",onClick:()=>i(!1),"aria-label":"Close the agent",children:a.jsx(zt,{size:16})})]})]}),a.jsxs("div",{className:"ws-agent-thread",ref:z,children:[!l.length&&a.jsxs("div",{className:"ws-agent-hello",children:[a.jsxs("p",{children:[a.jsxs("b",{children:["Hi ",t.userName.split(" ")[0],"."]})," I can tell you what needs attention across your leads, tasks, calls and deals, draft emails for you to review, and set up tasks."]}),!t.aiReady&&a.jsx("p",{className:"ws-agent-note",children:"The briefing works now. Email drafts and free questions need the AI model turned on in Settings → BlackSync AI."}),a.jsx("p",{className:"ws-agent-note",children:"I never send, delete or spend anything. You do that, in the CRM."})]}),l.map(s=>a.jsx("div",{className:"ws-agent-msg is-"+s.from+("type"in s?" is-"+s.type:""),children:s.from==="me"?a.jsx("p",{children:s.text}):a.jsx(Vt,{message:s,onDraft:y=>R(`Draft a follow-up email to ${y}`),onOpenDraft:T,onAddTask:_,onSkipTask:y=>r(P=>P.map(v=>v.id===y?{...v,done:"skipped"}:v))})},s.id)),e&&a.jsxs("div",{className:"ws-agent-msg is-agent is-typing","aria-label":"Working",children:[a.jsx("span",{}),a.jsx("span",{}),a.jsx("span",{})]})]}),a.jsxs("div",{className:"ws-agent-chips",children:[M.map(s=>a.jsx("button",{type:"button",onClick:s.act,disabled:e,children:s.label},s.label)),!!l.length&&a.jsx("button",{type:"button",onClick:()=>{r([]),h("idle")},disabled:e,children:"Clear"})]}),a.jsxs("form",{className:"ws-agent-input",onSubmit:s=>{s.preventDefault(),R(p)},children:[a.jsx("textarea",{ref:x,rows:1,value:p,maxLength:2e3,placeholder:"Ask, or tell me what to draft…","aria-label":"Message the agent",onChange:s=>I(s.target.value),onBlur:()=>{!e&&w==="listening"&&h("idle")},onKeyDown:s=>{s.key==="Enter"&&!s.shiftKey&&(s.preventDefault(),R(p))}}),a.jsx("button",{type:"submit",disabled:e||!p.trim(),"aria-label":"Send to the agent",children:a.jsx(Pt,{size:16})})]})]})]})}function Vt({message:t,onDraft:n,onOpenDraft:i,onAddTask:c,onSkipTask:u}){const[p,g]=S.useState(t.type==="draft"?t.draft.subject:""),[e,m]=S.useState(t.type==="draft"?t.draft.body:""),[w,h]=S.useState(!1);if(t.type==="brief")return a.jsxs("div",{className:"ws-agent-brief",children:[a.jsx("p",{children:t.text}),t.sections.map(l=>a.jsxs("section",{children:[a.jsxs("h4",{children:[l.title," ",a.jsx("small",{children:l.items.length})]}),a.jsx("ul",{children:l.items.map((r,z)=>a.jsxs("li",{children:[a.jsxs("a",{href:r.url??"#",children:[a.jsx("b",{children:r.title}),a.jsx("small",{children:r.detail})]}),r.lead_id&&a.jsx("button",{type:"button",onClick:()=>n(r.title),title:"Draft a follow-up email",children:a.jsx(Ct,{size:13})}),a.jsx(_e,{size:13,"aria-hidden":"true"})]},z))})]},l.key))]});if(t.type==="draft"){const l=t.draft;return a.jsxs("div",{className:"ws-agent-draft",children:[a.jsx("p",{children:t.text}),a.jsxs("div",{className:"ws-agent-mail",children:[a.jsxs("div",{children:[a.jsx("span",{children:"To"}),l.to?a.jsx("b",{children:l.to_name?`${l.to_name} <${l.to}>`:l.to}):a.jsxs("em",{children:["No email on file for ",l.lead]})]}),a.jsxs("label",{children:[a.jsx("span",{children:"Subject"}),a.jsx("input",{value:p,onChange:r=>g(r.target.value),maxLength:255})]}),a.jsx("textarea",{value:e,onChange:r=>m(r.target.value),rows:8,"aria-label":"Email body"})]}),a.jsxs("div",{className:"ws-agent-actions",children:[a.jsxs("button",{type:"button",className:"is-primary",onClick:()=>i({...l,subject:p,body:e}),children:["Review & send from lead",a.jsx(_e,{size:14})]}),a.jsxs("button",{type:"button",onClick:()=>{var r;(r=navigator.clipboard)==null||r.writeText(`Subject: ${p}

${e}`),h(!0),setTimeout(()=>h(!1),1600)},children:[w?a.jsx(jt,{size:14}):a.jsx(Lt,{size:14}),w?"Copied":"Copy"]})]})]})}if(t.type==="task"){const l=t.task;return a.jsxs("div",{className:"ws-agent-task",children:[a.jsx("p",{children:t.text}),a.jsxs("div",{className:"ws-agent-taskcard",children:[a.jsx(Mt,{size:15}),a.jsxs("div",{children:[a.jsx("b",{children:l.title}),a.jsx("small",{children:[l.due?"Due "+new Date(l.due+"T12:00:00").toLocaleDateString(void 0,{weekday:"short",month:"short",day:"numeric"}):"No due date",l.lead].filter(Boolean).join(" · ")})]})]}),t.done?a.jsx("p",{className:"ws-agent-note",children:t.done==="added"?"Added to your tasks.":"Skipped."}):a.jsxs("div",{className:"ws-agent-actions",children:[a.jsx("button",{type:"button",className:"is-primary",onClick:()=>c(t),children:"Add task"}),a.jsx("button",{type:"button",onClick:()=>u(t.id),children:"Not now"})]})]})}return a.jsx("p",{children:t.text})}const Ge=document.getElementById("ws-agent"),qe=document.getElementById("ws-agent-config");Ge&&qe&&kt.createRoot(Ge).render(a.jsx($t,{config:JSON.parse(qe.textContent||"{}")}));

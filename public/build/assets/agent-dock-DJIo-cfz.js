import{r as p,j as o,c as jt}from"./index-Bk8vT4bD.js";import{u as Ct,A as Lt,m as Ve,a as Mt,b as $e}from"./arrow-up-CPkB0FwZ.js";import{S as Ft}from"./sparkles-CvoYp9px.js";import{c as ne,X as _t,M as Nt,C as Ot}from"./x-iMidCKxc.js";import"./_commonjsHelpers-CqkleIqs.js";const lt={name:"copy",size:24,node:[["rect",{width:"14",height:"14",x:"8",y:"8",rx:"2",ry:"2",key:"17jyea"}],["path",{d:"M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2",key:"zix9uf"}]]};lt.node;const Ut=ne(lt),ct={name:"mic",size:24,node:[["path",{d:"M12 19v3",key:"npa21l"}],["path",{d:"M19 10v2a7 7 0 0 1-14 0v-2",key:"1vc78b"}],["rect",{x:"9",y:"2",width:"6",height:"13",rx:"3",key:"s6n7sd"}]]};ct.node;const Dt=ne(ct),ut={name:"square-check-big",size:24,node:[["path",{d:"M21 10.656V19a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h12.344",key:"2acyp4"}],["path",{d:"m9 11 3 3L22 4",key:"1pflzl"}]],aliases:["check-square"]};ut.node;const Bt=ne(ut),ht={name:"square",size:24,node:[["rect",{width:"18",height:"18",x:"3",y:"3",rx:"2",key:"afitv7"}]]};ht.node;const It=ne(ht),ft={name:"volume-2",size:24,node:[["path",{d:"M11 4.702a.705.705 0 0 0-1.203-.498L6.413 7.587A1.4 1.4 0 0 1 5.416 8H3a1 1 0 0 0-1 1v6a1 1 0 0 0 1 1h2.416a1.4 1.4 0 0 1 .997.413l3.383 3.384A.705.705 0 0 0 11 19.298z",key:"uqj9uw"}],["path",{d:"M16 9a5 5 0 0 1 0 6",key:"1q6k2b"}],["path",{d:"M19.364 18.364a9 9 0 0 0 0-12.728",key:"ijwkga"}]]};ft.node;const Yt=ne(ft),dt={name:"volume-x",size:24,node:[["path",{d:"M11 4.702a.7.7 0 0 0-1.203-.498L6.413 7.587A1.4 1.4 0 0 1 5.416 8H3a1 1 0 0 0-1 1v6a1 1 0 0 0 1 1h2.416a1.4 1.4 0 0 1 .997.413l3.383 3.384A.7.7 0 0 0 11 19.298z",key:"1p7khw"}],["path",{d:"m16.5 14.5 5-5",key:"cul3yw"}],["path",{d:"m16.5 9.5 5 5",key:"1akey5"}]]};dt.node;const Wt=ne(dt);function mt(t){let s=t;return()=>{s=s+1831565813|0;let i=Math.imul(s^s>>>15,1|s);return i=i+Math.imul(i^i>>>7,61|i)^i,((i^i>>>14)>>>0)/4294967296}}const qt=t=>Math.min(1,Math.max(0,t));function Ne(t,s,i){const h=qt((i-t)/(s-t));return h*h*(3-2*h)}function He(t,s,i){const h=Math.max(i-Math.abs(t-s),0)/i;return Math.max(t,s)+h*h*i*.25}function pt(t){const s=Math.hypot(t[0],t[1],t[2])||1;return[t[0]/s,t[1]/s,t[2]/s]}function gt(t,s){const i=new Float32Array(t*3),h=new Float32Array(t*3);for(let d=0;d<t;d++){const[w,y]=s(d);i.set(w,d*3),h.set(y,d*3)}return{pos:i,nor:h}}const Te=1,Gt=-1.1,de=.05,Oe=.16,ue=-.1;function ae(t){const s=(t-.5)/.5;let i=0,h=0;if(Math.abs(s)<1){const y=Math.sqrt(1-s*s);i=.37*y*(1+.3*s),h=.42*y*(1+.2*s)}let d=0,w=0;if(t<.3){const y=Oe+(ue-t)*1.9;d=-He(-He(Oe,y,.16),-1,.3),w=Oe+.14*Ne(ue,ue-.5,t)}return{rx:He(i,d,.03),rz:He(h,w,.03),cz:-.03+.07*Ne(-.1,.25,t),n:2+.6*Ne(ue-.05,ue-.55,t)}}function he(t,s){const{rx:i,rz:h,cz:d,n:w}=ae(t),y=Math.cos(s),e=Math.sin(s),x=2/w;return[i*Math.sign(y)*Math.abs(y)**x,t,d+h*Math.sign(e)*Math.abs(e)**x]}function Kt(t){const s=mt(7),i=600,h=(Te-Gt)/i,d=new Float32Array(i);let w=0;for(let e=0;e<i;e++){const x=ae(Te-e*h),b=ae(Te-(e+1)*h),u=x.rx+x.rz+b.rx+b.rz,l=Math.hypot(h,(b.rx+b.rz-x.rx-x.rz)/2);w+=u*l,d[e]=w}const y=.004;return gt(t,()=>{const e=s()*w;let x=0,b=i-1;for(;x<b;){const P=x+b>>1;d[P]<e?x=P+1:b=P}const u=Te-(x+s())*h,{rx:l,rz:r}=ae(u),z=Math.max(l,r)||1;let v=0;for(let P=0;P<12;P++){v=s()*Math.PI*2;const Q=Math.hypot(l*Math.sin(v),r*Math.cos(v));if(s()*z<=Q)break}const R=he(u,v),F=he(u,v+y),m=he(u,v-y),C=he(u+y,v),D=he(u-y,v),U=[F[0]-m[0],F[1]-m[1],F[2]-m[2]],E=[C[0]-D[0],C[1]-D[1],C[2]-D[2]];let L=pt([U[1]*E[2]-U[2]*E[1],U[2]*E[0]-U[0]*E[2],U[0]*E[1]-U[1]*E[0]]);return R[0]*L[0]+(Math.max(0,u-.5)+.05)*L[1]+(R[2]-ae(u).cz)*L[2]<0&&(L=[-L[0],-L[1],-L[2]]),R[1]+=de,[R,L]})}const X={x:.15,y:de+.47,halfWidth:.066,halfHeight:.02};function Xt(t){const s=mt(83);return gt(t,i=>{const h=i%2===0?1:-1;let d=0,w=0;do d=s()*2-1,w=s()*2-1;while(Math.abs(w)>(1-d*d)**.7);const y=h*(X.x+d*X.halfWidth),e=X.y+w*X.halfHeight+.012*d,{rx:x,rz:b,cz:u,n:l}=ae(e-de),z=(1-Math.min(.999,Math.abs(y)/x)**l)**(1/l),v=u+b*z+.006;return[[y,e,v],pt([y/(x*x),0,b*z/(b*b)])]})}const Jt=-.72,Vt=1,$t=`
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
const float CHIN = ${de.toFixed(3)};
const float HUG_CUT = ${Jt.toFixed(3)};
const float HUG_SINK = 0.3;
uniform float uHugGain;
const vec2 EYE = vec2(${X.x.toFixed(3)}, ${X.y.toFixed(3)});
const vec2 EYE_HALF = vec2(${X.halfWidth.toFixed(3)}, ${X.halfHeight.toFixed(3)});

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
`,Qt=`
precision mediump float;
varying float vAlpha;
varying vec3 vColor;

void main() {
  float d = length(gl_PointCoord - 0.5);
  float a = smoothstep(0.5, 0.25, d) * vAlpha;
  gl_FragColor = vec4(vColor * a, a);
}
`,Qe={listening:"uListen",thinking:"uThink",research:"uGrid",review:"uRows",analyse:"uBars",voice:"uVoice",reading:"uEyes",halo:"uHalo",speaking:"uSpeak",error:"uGlitch",asleep:"uSleep",streaming:"uShed"},Ze={listening:{yaw:0,pitch:.16,roll:0,follow:.5},thinking:{yaw:.34,pitch:-.16,roll:0,follow:.15},voice:{yaw:0,pitch:.05,roll:.12,follow:.2},reading:{yaw:0,pitch:.1,roll:0,follow:.45},halo:{yaw:0,pitch:-.06,roll:0,follow:.6},error:{yaw:0,pitch:.04,roll:-.1,follow:.3},asleep:{yaw:0,pitch:.34,roll:.1,follow:0},streaming:{yaw:.25,pitch:-.04,roll:0,follow:.3}},et={yaw:0,pitch:0,roll:0,follow:1};function tt(t,s,i){const h=t.createShader(s);return h?(t.shaderSource(h,i),t.compileShader(h),t.getShaderParameter(h,t.COMPILE_STATUS)?h:null):null}const oe=(t,s,i)=>Math.min(i,Math.max(s,t));function Zt(t,{reduced:s,pointer:i,level:h,rig:d,mouth:w,density:y}){const e=t.getContext("webgl",{alpha:!0,antialias:!1,premultipliedAlpha:!0});if(!e)return null;const x=tt(e,e.VERTEX_SHADER,$t),b=tt(e,e.FRAGMENT_SHADER,Qt),u=e.createProgram();if(!x||!b||!u||(e.attachShader(u,x),e.attachShader(u,b),e.linkProgram(u),!e.getProgramParameter(u,e.LINK_STATUS)))return null;e.useProgram(u);const l=y??(window.innerWidth<640?3e4:7e4),r=2400,z=18e3,v=3600,R=5e3,F=2*(v+R),m=l+r+z+F,C=l+r+z,D=Kt(l),U=Xt(r),E={pos:new Float32Array(m*3),nor:new Float32Array(m*3)};E.pos.set(D.pos),E.pos.set(U.pos,l*3),E.nor.set(D.nor),E.nor.set(U.nor,l*3);for(let a=l+r;a<C;a++)E.pos[a*3+1]=de+.86,E.nor[a*3+1]=1;const L=new Float32Array(m);L.fill(1,l,l+r),L.fill(2,l+r,C);const W=new Float32Array(m*3);for(let a=0;a<2;a++){const g=C+a*(v+R);for(let H=0;H<v+R;H++){const S=g+H,M=H>=v;L[S]=M?4:3,W[S*3]=M?(H-v+Math.random())/R:Math.random(),W[S*3+1]=Math.random(),W[S*3+2]=a;const T=Math.random()*Math.PI*2;E.nor[S*3]=Math.cos(T),E.nor[S*3+1]=Math.sin(T)}}const P=new Float32Array(m*3),Q=new Float32Array(m*3),se=new Float32Array(m*3),J=new Float32Array(m),G=new Float32Array(m*3);for(let a=0;a<m;a++){J[a]=14+Math.random()*26;for(let g=0;g<3;g++)G[a*3+g]=Math.random()}if(Q.set(E.nor),s)P.set(E.pos);else for(let a=0;a<m*3;a++)P[a]=(Math.random()-.5)*6;const V=(a,g,H,S=3)=>{const M=e.createBuffer(),T=e.getAttribLocation(u,a);return e.bindBuffer(e.ARRAY_BUFFER,M),e.bufferData(e.ARRAY_BUFFER,g,H),e.enableVertexAttribArray(T),e.vertexAttribPointer(T,S,e.FLOAT,!1,0,0),M},Pe=V("aPos",P,e.DYNAMIC_DRAW);V("aNor",Q,e.STATIC_DRAW),V("aSeed",G,e.STATIC_DRAW),V("aKind",L,e.STATIC_DRAW,1),V("aArm",W,e.STATIC_DRAW);const A=a=>e.getUniformLocation(u,a),ze=A("uCenter"),je=A("uScale"),n=A("uSize"),f=A("uTime"),k=A("uBody"),c=A("uHead"),_=A("uRoll"),N=A("uPointer"),Z=A("uRipple"),ee=A("uLevel"),xt=A("uMouth"),wt=A("uHaloStyle"),ie=["uArmA0","uArmA1","uArmB0","uArmB1","uArmC0","uArmC1","uRect0","uRect1"].map(A),vt=A("uOcc"),De=A("uOccOn"),bt=A("uHug"),Be=A("uHugOn"),Ie=A("uHugFlow");let Ye=0;const St=A("uHugGain"),kt=A("uPx"),At=A("uDpr"),Et=A("uDensity"),me=Object.keys(Qe),Ht=me.map(a=>A(Qe[a])),pe=me.map(()=>0);e.disable(e.DEPTH_TEST),e.enable(e.BLEND),e.blendFunc(e.ONE,e.ONE_MINUS_SRC_ALPHA),e.clearColor(0,0,0,0);let ge="idle",Y={width:0,height:0,cx:0,cy:0,unit:100},re=1,ye=0,xe=0,we=0,ve=0,te=1,be=0,Se=0,Ce=0,Le=0,Me=0,Fe=100,We=0,ke=0;const Tt=a=>{const g=Math.exp(-a*7),H=E.pos;for(let q=0;q<m;q++){const Ee=J[q]*a;for(let K=q*3,zt=K+3;K<zt;K++){const Je=(se[K]+(H[K]-P[K])*Ee)*g;se[K]=Je,P[K]+=Je*a}}const S=Math.min(1,a*2.6);me.forEach((q,Ee)=>{pe[Ee]+=((ge===q?1:0)-pe[Ee])*S});const M=Ze[ge]??et;xe+=(M.yaw-xe)*S,we+=(M.pitch-we)*S,ve+=(M.roll-ve)*S,te+=(M.follow-te)*S;const T=ge==="voice"?oe(h.current,0,1):0;ke+=(T-ke)*Math.min(1,a*(T>ke?20:6));const{x:O,y:I,on:B}=i.current,$=t.getBoundingClientRect(),j=(O-$.left-Y.cx)/Y.unit,Ae=-(I-$.top-Y.cy)/Y.unit;if(Me+=((B?1:0)-Me)*Math.min(1,a*5),B){const q=Math.min(1,a*12);Ce+=(j-Ce)*q,Le+=(Ae-Le)*q}const Xe=Math.min(1,a*3);be+=((B?oe(j/3.5,-1,1):0)-be)*Xe,Se+=((B?oe(-Ae/3,-1,1):0)-Se)*Xe,Fe+=a},Rt=()=>{const a=d==null?void 0:d.current;a&&(Y.cx=a.x,Y.cy=a.y,Y.unit=Math.max(1,a.u));const{width:g,height:H,cx:S,cy:M,unit:T}=Y;e.uniform2f(ze,S/g*2-1,1-M/H*2),e.uniform2f(je,T*2/g,T*2/H),e.uniform1f(n,Math.max(1,T*.0052)*re),e.uniform1f(kt,1/T),e.uniform1f(At,re),e.uniform1f(Et,oe((T/150)**.9,.16,1));const O=B=>(B-S)/T,I=B=>-(B-M)/T;if(!a){for(const B of ie)e.uniform4f(B,0,0,0,0);e.uniform2f(De,0,0),e.uniform3f(Be,0,0,0),e.uniform3f(Ie,0,0,14/T);return}["r","l"].forEach((B,$)=>{const j=Ae=>a[B+Ae]??0;e.uniform4f(ie[$],O(j("Hx")),I(j("Hy")),j("Reach"),j("Bend")),e.uniform4f(ie[2+$],O(j("Ex")),I(j("Ey")),j("Line"),j("Ring")),e.uniform4f(ie[4+$],j("Dust"),j("Warm"),j("Occlude"),0),e.uniform4f(ie[6+$],O(j("RectL")),I(j("RectT")),O(j("RectR")),I(j("RectB")))}),e.uniform4f(vt,O(a.occL),I(a.occT),O(a.occR),I(a.occB)),e.uniform2f(De,a.occOn,a.occInset/T),e.uniform4f(bt,O(a.hugL),I(a.hugT),O(a.hugR),I(a.hugB)),e.uniform3f(Be,a.hug,a.hugScan,I(a.hugScanY)),e.uniform3f(Ie,a.hugFlow??0,Ye,(a.hugRad??14)/T),e.uniform1f(St,Vt)},le=()=>{if(!Y.width)return;e.clear(e.COLOR_BUFFER_BIT),Rt(),e.uniform1f(f,ye);const a=d==null?void 0:d.current;e.uniform2f(c,xe+be*.5*te+((a==null?void 0:a.yaw)??0),we+Se*.24*te+((a==null?void 0:a.pitch)??0)),e.uniform2f(k,be*.12*te+Math.sin(ye*.4)*.05,Se*.05*te+Math.sin(ye*.31)*.02),e.uniform1f(_,ve+((a==null?void 0:a.roll)??0)),e.uniform1f(ee,ke);const g=w==null?void 0:w.current;e.uniform2f(xt,g?oe(g.open,0,1):-1,g?g.wide:1),e.uniform3f(N,Ce,Le,Me),e.uniform2f(Z,Fe,We),Ht.forEach((H,S)=>e.uniform1f(H,pe[S])),e.bindBuffer(e.ARRAY_BUFFER,Pe),e.bufferSubData(e.ARRAY_BUFFER,0,P),e.drawArrays(e.POINTS,0,m)};let ce=0,_e=0;const qe=a=>{var H;const g=Math.min(.033,(a-_e)/1e3);_e=a,ye+=g,Ye+=g*oe(((H=d==null?void 0:d.current)==null?void 0:H.hugFlow)??0,0,1),Tt(g),le(),ce=requestAnimationFrame(qe)},Pt=()=>{ce||s||(_e=performance.now(),ce=requestAnimationFrame(qe))},Ge=()=>{cancelAnimationFrame(ce),ce=0},Ke=new IntersectionObserver(([a])=>a.isIntersecting?Pt():Ge());return Ke.observe(t),{setState(a){if(ge=a,!s)return;me.forEach((H,S)=>pe[S]=a===H?1:0);const g=Ze[a]??et;xe=g.yaw,we=g.pitch,ve=g.roll,le()},setHaloStyle(a){e.uniform1f(wt,a),s&&le()},ripple(a){s||(Fe=0,We=a)},refresh(){le()},pulse(){if(s)return;const a=E.nor;for(let g=0;g<m;g++){const H=.5+Math.random()*1.1;for(let S=g*3,M=S+3;S<M;S++)se[S]+=a[S]*H}},setFrame(a,g,H,S,M){re=Math.min(window.devicePixelRatio||1,2);const T=Math.max(1,Math.round(a*re)),O=Math.max(1,Math.round(g*re));(t.width!==T||t.height!==O)&&(t.width=T,t.height=O,e.viewport(0,0,T,O)),Y={width:a,height:g,cx:H,cy:S,unit:M},s&&le()},destroy(){Ge(),Ke.disconnect()}}}const yt="(prefers-reduced-motion: reduce)";function eo(t){const s=window.matchMedia(yt);return s.addEventListener("change",t),()=>s.removeEventListener("change",t)}function to(){return p.useSyncExternalStore(eo,()=>window.matchMedia(yt).matches,()=>!1)}const oo=2.25;function ao({state:t="idle",level:s,followCursor:i=!0,className:h,density:d}){const w=p.useRef(null),y=p.useRef(null),e=p.useRef(null),x=p.useRef({x:0,y:0,on:!1}),b=p.useRef(0),u=to();p.useEffect(()=>{const r=w.current,z=y.current;if(!r||!z)return;const v=Zt(r,{reduced:u,pointer:x,level:b,density:d});if(!v)return;e.current=v,v.setState(t);const R=()=>{const m=r.getBoundingClientRect(),C=z.getBoundingClientRect();!m.width||!m.height||v.setFrame(m.width,m.height,C.left-m.left+C.width/2,C.top-m.top+C.height/2,C.height/oo)},F=new ResizeObserver(R);return F.observe(r),F.observe(z),R(),()=>{F.disconnect(),v.destroy(),e.current=null}},[u,d]),p.useEffect(()=>{var r;(r=e.current)==null||r.setState(t)},[t,u]),p.useEffect(()=>{if(t!=="voice"){b.current=0;return}if(s!==void 0){b.current=s;return}let r=0;const z=performance.now(),v=R=>{const F=(R-z)/1e3,m=Math.max(0,Math.sin(F*1.3))**.4,C=.5+.5*Math.sin(F*17+Math.sin(F*5.3)*2);b.current=.12+.55*m*C,r=requestAnimationFrame(v)};return r=requestAnimationFrame(v),()=>cancelAnimationFrame(r)},[t,s]);const l=i&&t==="idle";return p.useEffect(()=>{l||(x.current={...x.current,on:!1})},[l]),o.jsx("div",{className:`overflow-hidden bg-black ${h??"relative h-[560px] w-full"}`,onPointerMove:r=>{r.pointerType!=="touch"&&(x.current={x:r.clientX,y:r.clientY,on:l})},onPointerLeave:()=>{x.current={...x.current,on:!1}},children:o.jsxs("div",{className:"relative h-full w-full",children:[o.jsx("canvas",{ref:w,"aria-hidden":!0,className:"pointer-events-none absolute inset-0 h-full w-full"}),o.jsx("div",{className:"absolute inset-0 grid place-items-center",children:o.jsx("div",{ref:y,className:"h-[80%] w-full"})})]})})}const ot="ws-agent-thread",Ue=()=>{var t;return((t=document.querySelector('meta[name="csrf-token"]'))==null?void 0:t.content)??""},fe=()=>Math.random().toString(36).slice(2,10),Re=typeof window<"u"?window.SpeechRecognition||window.webkitSpeechRecognition:void 0,at="ws-jarvis-voice",nt=typeof navigator<"u"&&/Mac|iPhone|iPad/.test(navigator.platform);async function st(t,s){const i=await fetch(t,{method:"POST",credentials:"same-origin",headers:{Accept:"application/json","Content-Type":"application/json","X-CSRF-TOKEN":Ue(),"X-Requested-With":"XMLHttpRequest"},body:JSON.stringify(s)}),h=await i.json().catch(()=>({}));if(i.status===429)throw new Error("Give me a few seconds: too many requests in a row.");if(!i.ok&&!h.reply)throw new Error(h.message||"Something went wrong. Try again.");return h}const no={idle:"Ready",listening:"Listening",voice:"Listening…",thinking:"Thinking",analyse:"Going through your CRM",review:"Writing",speaking:"Answering",error:"Something went wrong"};function so({config:t}){const[s,i]=p.useState(!1),[h,d]=p.useState(!1),[w,y]=p.useState(""),[e,x]=p.useState(!1),[b,u]=p.useState("idle"),[l,r]=p.useState(()=>{try{return JSON.parse(sessionStorage.getItem(ot)||"[]")}catch{return[]}}),z=p.useRef(null),v=p.useRef(null),R=p.useRef(null),F=Ct(),[m,C]=p.useState(()=>{try{return localStorage.getItem(at)==="1"}catch{return!1}}),[D,U]=p.useState(!1),E=p.useRef(null),L=p.useRef(null),W=p.useRef(!1),P=p.useCallback(()=>{var n,f;(n=L.current)==null||n.pause(),L.current=null;try{(f=window.speechSynthesis)==null||f.cancel()}catch{}},[]),Q=p.useCallback(async n=>{const f=n.replace(/\s+/g," ").trim().slice(0,900);if(!f)return;P();const k=()=>u(c=>c==="speaking"?"idle":c);u("speaking");try{if(t.speakUrl&&t.voice){const N=await fetch(t.speakUrl,{method:"POST",credentials:"same-origin",headers:{"Content-Type":"application/json","X-CSRF-TOKEN":Ue(),"X-Requested-With":"XMLHttpRequest"},body:JSON.stringify({text:f})});if(N.status===200){const Z=URL.createObjectURL(await N.blob()),ee=new Audio(Z);L.current=ee,ee.onended=()=>{URL.revokeObjectURL(Z),k()},ee.onerror=k,await ee.play();return}}if(!window.speechSynthesis){k();return}const c=new SpeechSynthesisUtterance(f);c.rate=1.04;const _=window.speechSynthesis.getVoices().find(N=>/en[-_]US/i.test(N.lang)&&/Samantha|Google US|Aria|Jenny|Natural/i.test(N.name));_&&(c.voice=_),c.onend=k,c.onerror=k,window.speechSynthesis.speak(c)}catch{k()}},[t.speakUrl,t.voice,P]),se=()=>C(n=>{const f=!n;try{localStorage.setItem(at,f?"1":"0")}catch{}return f||(P(),u("idle")),f});p.useEffect(()=>{try{sessionStorage.setItem(ot,JSON.stringify(l.slice(-30)))}catch{}},[l]),p.useEffect(()=>{var n;(n=z.current)==null||n.scrollTo({top:z.current.scrollHeight,behavior:F?"auto":"smooth"})},[l,e,F]),p.useEffect(()=>{const n=k=>{(k.metaKey||k.ctrlKey)&&!k.shiftKey&&k.key.toLowerCase()==="j"?(k.preventDefault(),i(c=>!c)):k.key==="Escape"&&s&&i(!1)};window.addEventListener("keydown",n);const f=()=>i(!0);return window.addEventListener("ws-agent-open",f),()=>{window.removeEventListener("keydown",n),window.removeEventListener("ws-agent-open",f)}},[s]),p.useEffect(()=>{var n;s?(d(!0),requestAnimationFrame(()=>{var f;return(f=v.current)==null?void 0:f.focus()})):(P(),(n=E.current)==null||n.abort())},[s,P]);const J=(n,f)=>{R.current&&clearTimeout(R.current),u(n),R.current=setTimeout(()=>u("idle"),f)},G=async(n,f="ask")=>{if(e)return;const k=n.trim();if(!(f==="ask"&&!k)){r(c=>[...c,{id:fe(),from:"me",text:f==="brief"?"What needs my attention?":k}]),y(""),x(!0),R.current&&clearTimeout(R.current),u(f==="brief"||/attention|brief|focus|today|priorit/i.test(k)?"analyse":/email|draft|write/i.test(k)?"review":"thinking");try{const c=f==="brief"?await st(t.briefUrl,{}):await st(t.askUrl,{message:k}),_={id:fe(),from:"agent",text:String(c.reply||"")},N=c.type==="brief"?{..._,type:"brief",sections:c.sections||[]}:c.type==="draft"?{..._,type:"draft",draft:c.draft}:c.type==="task"?{..._,type:"task",task:c.task}:{..._,type:c.type==="error"?"error":"answer"};r(Z=>[...Z,N]),(m||W.current)&&c.type!=="error"&&N.text?Q(N.text):J(c.type==="error"?"error":"speaking",c.type==="error"?2600:2400),W.current=!1}catch(c){r(_=>[..._,{id:fe(),from:"agent",type:"error",text:c instanceof Error?c.message:"Something went wrong."}]),J("error",2600)}finally{x(!1)}}},V=()=>{var k;if(!Re)return;if(D){(k=E.current)==null||k.stop();return}P();const n=new Re;n.lang=navigator.language||"en-US",n.interimResults=!0,n.continuous=!1;let f="";n.onresult=c=>{f=Array.from(c.results).map(_=>{var N;return((N=_[0])==null?void 0:N.transcript)??""}).join(" ").trim(),y(f)},n.onerror=c=>{(c.error==="not-allowed"||c.error==="service-not-allowed")&&r(_=>[..._,{id:fe(),from:"agent",type:"error",text:"Microphone access is blocked. Allow it for this site in the browser, then try again."}])},n.onend=()=>{U(!1),E.current=null,f?(W.current=!0,G(f)):u("idle")},E.current=n,U(!0),u("voice");try{n.start()}catch{U(!1),u("idle")}},Pe=n=>{y(n),!e&&(R.current&&clearTimeout(R.current),u(n.trim()?"listening":"idle"))},A=async n=>{try{if(!(await fetch(t.tasksUrl,{method:"POST",credentials:"same-origin",headers:{Accept:"application/json","Content-Type":"application/json","X-CSRF-TOKEN":Ue(),"X-Requested-With":"XMLHttpRequest"},body:JSON.stringify({title:n.task.title,due:n.task.due,organization_id:n.task.organization_id})})).ok)throw new Error;r(k=>k.map(c=>c.id===n.id?{...c,done:"added"}:c)),J("speaking",1200)}catch{r(f=>[...f,{id:fe(),from:"agent",type:"error",text:"That task was not added. Try again from the Tasks board."}]),J("error",2600)}},ze=n=>{try{sessionStorage.setItem("ws-agent-draft",JSON.stringify({path:new URL(n.lead_url,location.origin).pathname,to:n.to,subject:n.subject,body:n.body}))}catch{}location.assign(n.lead_url+"#agent-draft")},je=[{label:"What needs my attention?",act:()=>G("","brief")},{label:"Draft a follow-up email…",act:()=>{var n;y("Draft a follow-up email to "),(n=v.current)==null||n.focus()}},{label:"Remind me to…",act:()=>{var n;y("Remind me tomorrow to "),(n=v.current)==null||n.focus()}}];return o.jsxs(o.Fragment,{children:[o.jsx(Lt,{children:!s&&o.jsxs(Ve.button,{type:"button",className:"ws-agent-fab",onClick:()=>i(!0),"aria-label":`Open Jarvis (${nt?"⌘":"Ctrl"}+J)`,title:`Jarvis · ${nt?"⌘":"Ctrl"}+J`,initial:{opacity:0,scale:.6},animate:{opacity:1,scale:1},exit:{opacity:0,scale:.6},transition:{type:"spring",stiffness:380,damping:26},children:[o.jsx("span",{className:"ws-agent-orb","aria-hidden":"true"}),o.jsx(Ft,{size:18,strokeWidth:1.8,"aria-hidden":"true"})]},"agent-fab")}),h&&o.jsxs(Ve.section,{className:"ws-agent-panel",role:"dialog","aria-label":"Jarvis","aria-hidden":!s,initial:!1,animate:s?{opacity:1,y:0,scale:1,pointerEvents:"auto"}:{opacity:0,y:24,scale:.96,pointerEvents:"none"},transition:{type:"spring",stiffness:340,damping:30},style:{visibility:s?"visible":"hidden"},children:[o.jsxs("div",{className:"ws-agent-stage",children:[s&&o.jsx(ao,{state:b,density:16e3,className:"absolute inset-0"}),o.jsxs("header",{className:"ws-agent-head",children:[o.jsxs("div",{children:[o.jsx("b",{children:"Jarvis"}),o.jsxs("span",{"aria-live":"polite",children:[o.jsx("i",{className:"ws-agent-dot is-"+b}),no[b]??"Working"]})]}),o.jsxs("div",{className:"ws-agent-headbtns",children:[o.jsx("button",{type:"button",onClick:se,"aria-pressed":m,"aria-label":m?"Stop reading replies aloud":"Read replies aloud",title:m?"Voice on":"Voice off",children:m?o.jsx(Yt,{size:16}):o.jsx(Wt,{size:16})}),o.jsx("button",{type:"button",onClick:()=>i(!1),"aria-label":"Close Jarvis",children:o.jsx(_t,{size:16})})]})]})]}),o.jsxs("div",{className:"ws-agent-thread",ref:z,children:[!l.length&&o.jsxs("div",{className:"ws-agent-hello",children:[o.jsxs("p",{children:[o.jsxs("b",{children:["Hi ",t.userName.split(" ")[0],", I'm Jarvis."]})," I can tell you what needs attention across your leads, tasks, calls and deals, draft emails for you to review, and set up tasks."]}),!t.aiReady&&o.jsx("p",{className:"ws-agent-note",children:"The briefing works now. Email drafts and free questions need the AI model turned on in Settings → BlackSync AI."}),Re&&o.jsx("p",{className:"ws-agent-note",children:"Tap the mic to talk to me; turn on the speaker to hear replies."}),o.jsx("p",{className:"ws-agent-note",children:"I never send, delete or spend anything. You do that, in the CRM."})]}),l.map(n=>o.jsx("div",{className:"ws-agent-msg is-"+n.from+("type"in n?" is-"+n.type:""),children:n.from==="me"?o.jsx("p",{children:n.text}):o.jsx(io,{message:n,onDraft:f=>G(`Draft a follow-up email to ${f}`),onOpenDraft:ze,onAddTask:A,onSkipTask:f=>r(k=>k.map(c=>c.id===f?{...c,done:"skipped"}:c))})},n.id)),e&&o.jsxs("div",{className:"ws-agent-msg is-agent is-typing","aria-label":"Working",children:[o.jsx("span",{}),o.jsx("span",{}),o.jsx("span",{})]})]}),o.jsxs("div",{className:"ws-agent-chips",children:[je.map(n=>o.jsx("button",{type:"button",onClick:n.act,disabled:e,children:n.label},n.label)),!!l.length&&o.jsx("button",{type:"button",onClick:()=>{r([]),u("idle")},disabled:e,children:"Clear"})]}),o.jsxs("form",{className:"ws-agent-input",onSubmit:n=>{n.preventDefault(),G(w)},children:[o.jsx("textarea",{ref:v,rows:1,value:w,maxLength:2e3,placeholder:"Ask Jarvis, or tell me what to draft…","aria-label":"Message Jarvis",onChange:n=>Pe(n.target.value),onBlur:()=>{!e&&b==="listening"&&u("idle")},onKeyDown:n=>{n.key==="Enter"&&!n.shiftKey&&(n.preventDefault(),G(w))}}),Re&&o.jsx("button",{type:"button",className:"ws-agent-mic"+(D?" is-on":""),onClick:V,disabled:e,"aria-pressed":D,"aria-label":D?"Stop listening":"Talk to Jarvis",children:D?o.jsx(It,{size:14}):o.jsx(Dt,{size:16})}),o.jsx("button",{type:"submit",disabled:e||!w.trim(),"aria-label":"Send to Jarvis",children:o.jsx(Mt,{size:16})})]})]})]})}function io({message:t,onDraft:s,onOpenDraft:i,onAddTask:h,onSkipTask:d}){const[w,y]=p.useState(t.type==="draft"?t.draft.subject:""),[e,x]=p.useState(t.type==="draft"?t.draft.body:""),[b,u]=p.useState(!1);if(t.type==="brief")return o.jsxs("div",{className:"ws-agent-brief",children:[o.jsx("p",{children:t.text}),t.sections.map(l=>o.jsxs("section",{children:[o.jsxs("h4",{children:[l.title," ",o.jsx("small",{children:l.items.length})]}),o.jsx("ul",{children:l.items.map((r,z)=>o.jsxs("li",{children:[o.jsxs("a",{href:r.url??"#",children:[o.jsx("b",{children:r.title}),o.jsx("small",{children:r.detail})]}),r.lead_id&&o.jsx("button",{type:"button",onClick:()=>s(r.title),title:"Draft a follow-up email",children:o.jsx(Nt,{size:13})}),o.jsx($e,{size:13,"aria-hidden":"true"})]},z))})]},l.key))]});if(t.type==="draft"){const l=t.draft;return o.jsxs("div",{className:"ws-agent-draft",children:[o.jsx("p",{children:t.text}),o.jsxs("div",{className:"ws-agent-mail",children:[o.jsxs("div",{children:[o.jsx("span",{children:"To"}),l.to?o.jsx("b",{children:l.to_name?`${l.to_name} <${l.to}>`:l.to}):o.jsxs("em",{children:["No email on file for ",l.lead]})]}),o.jsxs("label",{children:[o.jsx("span",{children:"Subject"}),o.jsx("input",{value:w,onChange:r=>y(r.target.value),maxLength:255})]}),o.jsx("textarea",{value:e,onChange:r=>x(r.target.value),rows:8,"aria-label":"Email body"})]}),o.jsxs("div",{className:"ws-agent-actions",children:[o.jsxs("button",{type:"button",className:"is-primary",onClick:()=>i({...l,subject:w,body:e}),children:["Review & send from lead",o.jsx($e,{size:14})]}),o.jsxs("button",{type:"button",onClick:()=>{var r;(r=navigator.clipboard)==null||r.writeText(`Subject: ${w}

${e}`),u(!0),setTimeout(()=>u(!1),1600)},children:[b?o.jsx(Ot,{size:14}):o.jsx(Ut,{size:14}),b?"Copied":"Copy"]})]})]})}if(t.type==="task"){const l=t.task;return o.jsxs("div",{className:"ws-agent-task",children:[o.jsx("p",{children:t.text}),o.jsxs("div",{className:"ws-agent-taskcard",children:[o.jsx(Bt,{size:15}),o.jsxs("div",{children:[o.jsx("b",{children:l.title}),o.jsx("small",{children:[l.due?"Due "+new Date(l.due+"T12:00:00").toLocaleDateString(void 0,{weekday:"short",month:"short",day:"numeric"}):"No due date",l.lead].filter(Boolean).join(" · ")})]})]}),t.done?o.jsx("p",{className:"ws-agent-note",children:t.done==="added"?"Added to your tasks.":"Skipped."}):o.jsxs("div",{className:"ws-agent-actions",children:[o.jsx("button",{type:"button",className:"is-primary",onClick:()=>h(t),children:"Add task"}),o.jsx("button",{type:"button",onClick:()=>d(t.id),children:"Not now"})]})]})}return o.jsx("p",{children:t.text})}const it=document.getElementById("ws-agent"),rt=document.getElementById("ws-agent-config");it&&rt&&jt.createRoot(it).render(o.jsx(so,{config:JSON.parse(rt.textContent||"{}")}));
